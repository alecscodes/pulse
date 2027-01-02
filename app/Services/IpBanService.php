<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

class IpBanService
{
    private const int CACHE_TTL = 3600;

    private const int MAX_LOGIN_ATTEMPTS = 2;

    private const int BAN_DAYS = 90;

    private const string SUSPICIOUS_PATHS = '~
        (?:^|/)\.(?!well-known(?:/|$))      # hidden files: .env, .git, .aws
        | \.(?:php\d?|phtml|aspx?|jsp|cgi|env|sql|bak|old|swp|zip|rar|7z|tar|gz|tgz|pem|key|ini|ya?ml|log)$
        | (?:^|/)(?:wp-|wordpress|xmlrpc|phpmyadmin|pma|adminer|cgi-bin|vendor/|node_modules/|etc/passwd|actuator|solr|jenkins|boaform|hnap1|telescope|_ignition|server-status)
        | \.\./
    ~x';

    /**
     * Create a new service instance.
     */
    public function __construct(
        protected LogService $logService
    ) {}

    /**
     * Determine if the visitor is banned.
     */
    public function isBanned(Request $request): bool
    {
        $ip = $this->visitorIp($request);

        return $ip !== null
            && Cache::remember("banned_ip_{$ip}", self::CACHE_TTL, fn () => DB::table('banned_ips')->where('ip', $ip)->exists());
    }

    /**
     * Ban the visitor. Returns whether they are banned now.
     */
    public function ban(Request $request, ?string $reason = null): bool
    {
        $ip = $this->visitorIp($request);

        if ($ip === null || $this->isBanned($request)) {
            return $ip !== null;
        }

        DB::table('banned_ips')->insertOrIgnore([
            'ip' => $ip,
            'reason' => $reason === null ? null : Str::limit($reason, 250, '…'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget("banned_ip_{$ip}");

        $this->logService->warning('security', 'IP banned', [
            'ip' => $ip,
            'reason' => $reason,
            'path' => Str::limit($request->path(), 250, '…'),
        ]);

        return true;
    }

    /**
     * Count a failed login, and ban the visitor after too many.
     */
    public function recordFailedLogin(Request $request): bool
    {
        $ip = $this->visitorIp($request);

        if ($ip === null) {
            return false;
        }

        $key = $this->failedLoginsKey($ip);

        Cache::add($key, 0, self::CACHE_TTL);
        $count = Cache::increment($key);

        $this->logService->warning('security', 'Failed login attempt', [
            'ip' => $ip,
            'attempts' => $count,
            'email' => Str::limit((string) $request->input('email'), 250, '…'),
        ]);

        if ($count < self::MAX_LOGIN_ATTEMPTS) {
            return false;
        }

        Cache::forget($key);

        return $this->ban($request, 'Failed login attempts');
    }

    /**
     * Forget the failed attempts of someone who has now logged in.
     */
    public function clearFailedLogins(Request $request): void
    {
        $ip = $this->visitorIp($request);

        if ($ip !== null) {
            Cache::forget($this->failedLoginsKey($ip));
        }
    }

    /**
     * Lift the ban of an IP address. Older versions banned a single IPv6 address instead of its network.
     */
    public function unban(string $ip): bool
    {
        $network = $this->network($ip);
        $deleted = DB::table('banned_ips')->whereIn('ip', [$ip, $network])->delete() > 0;

        if ($deleted) {
            Cache::forget("banned_ip_{$network}");
            $this->logService->info('security', 'IP unbanned', ['ip' => $ip]);
        }

        return $deleted;
    }

    /**
     * Lift every ban.
     */
    public function unbanAll(): int
    {
        $ips = DB::table('banned_ips')->pluck('ip');
        $count = DB::table('banned_ips')->delete();

        foreach ($ips as $ip) {
            Cache::forget("banned_ip_{$ip}");
        }

        return $count;
    }

    /**
     * Remove the bans that have expired.
     */
    public function unbanExpired(): int
    {
        $cutoff = now()->subDays(self::BAN_DAYS);
        $ips = DB::table('banned_ips')->where('created_at', '<', $cutoff)->pluck('ip');
        $count = DB::table('banned_ips')->where('created_at', '<', $cutoff)->delete();

        foreach ($ips as $ip) {
            Cache::forget("banned_ip_{$ip}");
        }

        return $count;
    }

    /**
     * Whether only a vulnerability scanner would ask for this path. A mistyped address or an old
     * link is not a reason to ban anyone.
     */
    public function isSuspiciousPath(string $path): bool
    {
        $path = strtolower(rawurldecode($path));

        return Str::startsWith($path, 'storage/')
            ? ! file_exists(storage_path('app/public/'.Str::after($path, 'storage/')))
            : preg_match(self::SUSPICIOUS_PATHS, $path) === 1;
    }

    /**
     * Get what identifies a visitor. An IPv6 connection comes with a whole /64 network of addresses, so they count as one.
     */
    public function network(string $ip): string
    {
        return IpUtils::anonymize($ip, v4Bytes: 0);
    }

    /**
     * The visitor's public IP address. The framework has already sorted out trusted proxies, and private
     * addresses are never banned: they belong to a proxy or to the local network.
     */
    private function visitorIp(Request $request): ?string
    {
        $ip = $request->ip();

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false ? $this->network($ip) : null;
    }

    /**
     * Get the cache key that counts the failed logins of an IP address.
     */
    private function failedLoginsKey(string $ip): string
    {
        return "failed_login_{$ip}";
    }
}
