<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $token = DB::table('settings')->where('key', 'telegram_bot_token')->value('value');

        if (filled($token)) {
            DB::table('settings')->where('key', 'telegram_bot_token')->update(['value' => Crypt::encryptString($token)]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $token = DB::table('settings')->where('key', 'telegram_bot_token')->value('value');

        if (filled($token)) {
            DB::table('settings')->where('key', 'telegram_bot_token')->update(['value' => Crypt::decryptString($token)]);
        }
    }
};
