<?php

namespace App\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/** Validate and build one explicitly configured, strict-TLS SMTP profile. */
final class StrictSmtpProfile
{
    /** @return array{host:string,port:int,scheme:string,username:string,password:string,from_address:string,from_name:string,local_domain:string,timeout:int,ca_file:string} */
    public function validate(#[\SensitiveParameter] mixed $configuration, string $mailer): array
    {
        $keys = ['name', 'transport', 'enabled', 'host', 'port', 'scheme', 'username', 'password', 'from_address', 'from_name', 'local_domain', 'timeout', 'ca_file'];
        if (! app()->environment('production') || config('mail.default') !== 'array' || config('mail.driver') !== null
            || ! is_array($configuration) || array_diff(array_keys($configuration), $keys) !== []
            || ($configuration['transport'] ?? null) !== $mailer || ($configuration['enabled'] ?? null) !== true
            || (isset($configuration['name']) && $configuration['name'] !== $mailer)) {
            throw new \RuntimeException('SMTP_CONFIGURATION_INVALID');
        }
        $host = $configuration['host'] ?? null;
        $scheme = $configuration['scheme'] ?? null;
        $username = $configuration['username'] ?? null;
        $from = $configuration['from_address'] ?? null;
        $fromName = $configuration['from_name'] ?? null;
        $localDomain = $configuration['local_domain'] ?? null;
        $password = $configuration['password'] ?? null;
        $port = $configuration['port'] ?? null;
        $timeout = $configuration['timeout'] ?? null;
        if (! is_string($host) || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || ! in_array($scheme, ['smtp', 'smtps'], true)
            || ! is_int($port) || $port < 1 || $port > 65535
            || ! is_string($username) || filter_var($username, FILTER_VALIDATE_EMAIL) === false
            || ! is_string($from) || filter_var($from, FILTER_VALIDATE_EMAIL) === false
            || ! hash_equals(mb_strtolower($username), mb_strtolower($from))
            || ! is_string($fromName) || trim($fromName) === '' || strlen($fromName) > 120 || preg_match('/[\x00-\x1f\x7f]/', $fromName)
            || ! is_string($localDomain) || filter_var($localDomain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || ! is_int($timeout) || $timeout < 1 || $timeout > 10
            || ! is_string($password) || strlen($password) < 1 || strlen($password) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $password)) {
            throw new \RuntimeException('SMTP_CONFIGURATION_INVALID');
        }

        $ca = $configuration['ca_file'] ?? null;
        if (! is_string($ca) || strlen($ca) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $ca)
            || ! preg_match('~^(?:[A-Za-z]:/|/(?!/))~', str_replace('\\', '/', $ca))
            || is_link($ca) || ! is_file($ca) || ! is_readable($ca) || filesize($ca) < 1 || filesize($ca) > 4194304) {
            throw new \RuntimeException('SMTP_CONFIGURATION_INVALID');
        }
        for ($parent = dirname($ca); $parent !== dirname($parent); $parent = dirname($parent)) {
            if (is_link($parent)) {
                throw new \RuntimeException('SMTP_CONFIGURATION_INVALID');
            }
        }
        $resolved = realpath($ca);
        $pem = file_get_contents($ca);
        if ($resolved === false || $pem === false
            || ! preg_match('/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\r\n\s]+-----END CERTIFICATE-----/', $pem, $match)
            || @openssl_x509_read($match[0]) === false) {
            throw new \RuntimeException('SMTP_CONFIGURATION_INVALID');
        }

        return [
            'host' => mb_strtolower($host), 'port' => $port, 'scheme' => $scheme,
            'username' => $username, 'password' => $password, 'from_address' => $from,
            'from_name' => trim($fromName), 'local_domain' => mb_strtolower($localDomain),
            'timeout' => $timeout, 'ca_file' => $resolved,
        ];
    }

    /** @param array{host:string,port:int,scheme:string,username:string,password:string,from_address:string,from_name:string,local_domain:string,timeout:int,ca_file:string} $profile */
    public function transport(#[\SensitiveParameter] array $profile): EsmtpTransport
    {
        $implicitTls = $profile['scheme'] === 'smtps';
        $smtp = new EsmtpTransport($profile['host'], $profile['port'], $implicitTls);
        $smtp->setAutoTls(! $implicitTls)->setRequireTls(true)->setLocalDomain($profile['local_domain']);
        $smtp->setUsername($profile['username'])->setPassword($profile['password']);
        $stream = $smtp->getStream();
        if (! $stream instanceof SocketStream) {
            throw new \RuntimeException('SMTP_CONFIGURATION_INVALID');
        }
        $stream->setTimeout($profile['timeout']);
        $stream->setStreamOptions(['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false,
            'peer_name' => $profile['host'], 'cafile' => $profile['ca_file'],
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ]]);

        return $smtp;
    }
}
