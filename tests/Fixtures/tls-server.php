<?php

// A local HTTPS server. Its certificate ends the given number of days after it is made, so with 0 it has already
// expired. The address is printed once the server listens.

$key = openssl_pkey_new();
$certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'Pulse tests'], $key), null, $key, (int) $argv[1]);
openssl_x509_export($certificate, $certificatePem);
openssl_pkey_export($key, $keyPem);

$file = tmpfile();
fwrite($file, $certificatePem.$keyPem);

$context = stream_context_create(['ssl' => ['local_cert' => stream_get_meta_data($file)['uri']]]);
$server = stream_socket_server('ssl://127.0.0.1:0', context: $context);
echo 'https://'.stream_socket_get_name($server, false);

while (true) {
    @stream_socket_accept($server); // the client closes the connection as soon as it has the certificate
}
