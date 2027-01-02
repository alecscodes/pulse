<?php

// A local HTTPS server, for the host and the number of days given. With 0 days its certificate has expired by the next
// second. Once the server listens, it prints its address and the file to trust.

[, $host, $days] = $argv;

$key = openssl_pkey_new();
$certificate = openssl_csr_sign(openssl_csr_new(['commonName' => $host, 'organizationName' => 'Test CA'], $key), null, $key, (int) $days);
openssl_x509_export($certificate, $certificatePem);
openssl_pkey_export($key, $keyPem);

$file = tmpfile();
fwrite($file, $certificatePem.$keyPem);
$path = stream_get_meta_data($file)['uri'];

$server = stream_socket_server('ssl://127.0.0.1:0', context: stream_context_create(['ssl' => ['local_cert' => $path]]));
echo json_encode(['https://localhost:'.parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT), $path]);

while (true) {
    @stream_socket_accept($server); // the client closes the connection as soon as it has the certificate
}
