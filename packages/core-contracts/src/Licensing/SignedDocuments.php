<?php

declare(strict_types=1);

namespace Kampilo\Contracts\Licensing;

use DateTimeImmutable;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Eddsa;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use Lcobucci\JWT\Validation\Validator;
use Psr\Clock\ClockInterface;
use Throwable;

/** Standard EdDSA JWS with a closed Kampilo document schema; not an access token. */
final class SignedDocuments
{
    private const TYPE = 'kampilo-control+jwt';

    private const ISSUER = 'kampilo-control';

    private const ENVIRONMENTS = ['local', 'testing', 'production'];

    private const COMMON_FIELDS = ['document_type', 'organisation_id', 'issued_at', 'environment', 'instance_id'];

    /**
     * Public trust paths are configured locally, never read from the signed document.
     *
     * @param  array<string, string>  $trustedKeyPaths  Key ID => raw Ed25519 public key path.
     * @return array<string, mixed>
     */
    public static function verify(string $compact, array $trustedKeyPaths, string $instanceId, string $environment, int $now): array
    {
        if (! self::uuid($instanceId) || ! in_array($environment, self::ENVIRONMENTS, true) || $now < 1) {
            throw new DocumentFailure('verification_context_invalid');
        }
        if (strlen($compact) > 16384 || ! preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/D', $compact)) {
            throw new DocumentFailure('document_invalid');
        }

        try {
            $token = (new Parser(new JoseEncoder))->parse($compact);
        } catch (Throwable) {
            throw new DocumentFailure('document_invalid');
        }
        if (! $token instanceof UnencryptedToken) {
            throw new DocumentFailure('document_invalid');
        }
        $headers = $token->headers()->all();
        self::assertFields($headers, ['alg', 'typ', 'kid']);
        if ($headers['alg'] !== 'EdDSA' || $headers['typ'] !== self::TYPE || ! is_string($headers['kid'])) {
            throw new DocumentFailure('document_invalid');
        }
        self::assertKeyId($headers['kid']);
        if (! isset($trustedKeyPaths[$headers['kid']])) {
            throw new DocumentFailure('key_unknown');
        }
        $key = self::readKey($trustedKeyPaths[$headers['kid']], 32);
        try {
            if (! (new Validator)->validate($token, new SignedWith(new Eddsa, $key))) {
                throw new DocumentFailure('signature_invalid');
            }
        } catch (Throwable) {
            throw new DocumentFailure('signature_invalid');
        }

        $claims = $token->claims()->all();
        self::assertFields($claims, ['iss', 'aud', 'iat', 'nbf', 'exp', 'document']);
        if (! is_array($claims['document'])) {
            throw new DocumentFailure('document_invalid');
        }
        $payload = $claims['document'];
        self::assertPayload($payload);
        if ($payload['instance_id'] !== $instanceId || $claims['aud'] !== [$instanceId]) {
            throw new DocumentFailure('subject_mismatch');
        }
        if ($payload['environment'] !== $environment) {
            throw new DocumentFailure('environment_mismatch');
        }
        if ($claims['iss'] !== self::ISSUER) {
            throw new DocumentFailure('issuer_mismatch');
        }
        foreach (['iat' => $payload['issued_at'], 'nbf' => $payload['issued_at'], 'exp' => self::expiration($payload)] as $claim => $epoch) {
            if (! $claims[$claim] instanceof DateTimeImmutable || $claims[$claim]->getTimestamp() !== $epoch || $claims[$claim]->format('u') !== '000000') {
                throw new DocumentFailure('document_invalid');
            }
        }
        if ($payload['issued_at'] > $now) {
            throw new DocumentFailure('document_not_yet_valid');
        }
        if (self::expiration($payload) <= $now) {
            throw new DocumentFailure('document_expired');
        }
        $clock = new class($now) implements ClockInterface
        {
            public function __construct(private readonly int $epoch) {}

            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('@'.$this->epoch);
            }
        };
        if (! (new Validator)->validate($token, new IssuedBy(self::ISSUER), new PermittedFor($instanceId), new StrictValidAt($clock))) {
            throw new DocumentFailure('document_invalid');
        }

        return $payload;
    }

    /** @param array<string, mixed> $payload */
    private static function assertPayload(array $payload): void
    {
        $type = $payload['document_type'] ?? null;
        $fields = match ($type) {
            'command_receipt_request' => ['command_id', 'valid_until', 'target_command_id', 'document_hash'],
            'domain_report_request', 'grant_domain_management' => ['command_id', 'valid_until'],
            'grant_identity_management' => ['command_id', 'valid_until', 'revision'],
            'entitlement' => ['license_id', 'revision', 'status', 'apps', 'expires_at', 'grace_until'],
            'provision_organisation' => ['command_id', 'organisation_name', 'valid_until'],
            'resend_welcome' => ['command_id', 'organisation_name', 'valid_until', 'expected_admin_email'],
            'provision_organisation_admin' => ['command_id', 'organisation_name', 'valid_until', 'organisation_profile', 'administrator'],
            default => throw new DocumentFailure('document_type_invalid'),
        };
        if ($type === 'entitlement' && array_key_exists('app_scope', $payload)) {
            $fields[] = 'app_scope';
            if ($payload['app_scope'] !== 'all_approved') {
                throw new DocumentFailure('document_invalid');
            }
        }
        self::assertFields($payload, [...self::COMMON_FIELDS, ...$fields]);
        if (! self::uuid($payload['instance_id']) || ! self::uuid($payload['organisation_id']) || ! in_array($payload['environment'], self::ENVIRONMENTS, true) || ! self::epoch($payload['issued_at'])) {
            throw new DocumentFailure('document_invalid');
        }
        if (in_array($type, ['command_receipt_request', 'domain_report_request', 'grant_domain_management', 'grant_identity_management'], true)) {
            if (! self::uuid($payload['command_id']) || ! self::epoch($payload['valid_until']) || $payload['valid_until'] <= $payload['issued_at'] || $payload['valid_until'] > $payload['issued_at'] + 300) {
                throw new DocumentFailure('document_invalid');
            }

            if ($type === 'command_receipt_request' && (! self::uuid($payload['target_command_id']) || ! is_string($payload['document_hash']) || ! preg_match('/\A[a-f0-9]{64}\z/D', $payload['document_hash']))) {
                throw new DocumentFailure('document_invalid');
            }

            if ($type === 'grant_identity_management' && (! is_int($payload['revision']) || $payload['revision'] < 1 || $payload['revision'] > 2147483647)) {
                throw new DocumentFailure('document_invalid');
            }

            return;
        }
        if ($type === 'entitlement') {
            if (! self::uuid($payload['license_id']) || ! is_int($payload['revision']) || $payload['revision'] < 1 || ! in_array($payload['status'], ['active', 'revoked'], true) || ! is_array($payload['apps']) || ! array_is_list($payload['apps']) || count($payload['apps']) > 50 || ! self::epoch($payload['expires_at']) || ! self::epoch($payload['grace_until']) || $payload['expires_at'] <= $payload['issued_at'] || $payload['grace_until'] < $payload['expires_at']) {
                throw new DocumentFailure('document_invalid');
            }
            foreach ($payload['apps'] as $app) {
                if (! is_string($app) || ! preg_match('/\Akampilo\.[a-z][a-z0-9_.-]{0,79}\z/D', $app)) {
                    throw new DocumentFailure('document_invalid');
                }
            }
            if (count(array_unique($payload['apps'])) !== count($payload['apps'])) {
                throw new DocumentFailure('document_invalid');
            }
        } else {
            if ($type === 'resend_welcome' && (! is_string($payload['expected_admin_email']) || strlen($payload['expected_admin_email']) > 255 || ! filter_var($payload['expected_admin_email'], FILTER_VALIDATE_EMAIL))) {
                throw new DocumentFailure('document_invalid');
            }
            if ($type === 'provision_organisation_admin') {
                self::assertProfile($payload['organisation_profile'], false);
                self::assertProfile($payload['administrator'], true);
            }
            if (! self::uuid($payload['command_id']) || ! is_string($payload['organisation_name']) || trim($payload['organisation_name']) !== $payload['organisation_name'] || $payload['organisation_name'] === '' || ! preg_match('//u', $payload['organisation_name']) || mb_strlen($payload['organisation_name']) > 120 || preg_match('/[\x00-\x1F\x7F]/u', $payload['organisation_name']) || ! self::epoch($payload['valid_until']) || $payload['valid_until'] <= $payload['issued_at']) {
                throw new DocumentFailure('document_invalid');
            }
        }
    }

    private static function assertProfile(mixed $profile, bool $administrator): void
    {
        if (! is_array($profile)) {
            throw new DocumentFailure('document_invalid');
        }
        $fields = ['address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'email', 'phone'];
        self::assertFields($profile, [...$fields, ...($administrator ? ['first_name', 'name'] : ['company_number'])]);
        foreach ($profile as $field => $value) {
            if ($field === 'company_number' && $value === null) {
                continue;
            }
            $maximum = match ($field) {
                'email' => 255, 'first_name', 'name', 'address_city' => 120,
                'address_number', 'address_postal_code' => 30, 'address_country' => 80,
                'phone' => 40, 'company_number' => 64, default => 160,
            };
            if (! is_string($value) || trim($value) !== $value || $value === '' || ! preg_match('//u', $value) || mb_strlen($value) > $maximum || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
                throw new DocumentFailure('document_invalid');
            }
        }
        if (! filter_var($profile['email'], FILTER_VALIDATE_EMAIL) || ! preg_match('/^\+?[0-9][0-9() .\/-]{6,36}[0-9]$/D', $profile['phone'])) {
            throw new DocumentFailure('document_invalid');
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $fields
     */
    private static function assertFields(array $data, array $fields): void
    {
        $actual = array_keys($data);
        sort($actual);
        sort($fields);
        if ($actual !== $fields) {
            throw new DocumentFailure('document_fields_invalid');
        }
    }

    /** @param array<string, mixed> $payload */
    private static function expiration(array $payload): int
    {
        return (int) ($payload['document_type'] === 'entitlement' ? $payload['grace_until'] : $payload['valid_until']);
    }

    private static function assertKeyId(string $keyId): void
    {
        if (! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}\z/D', $keyId)) {
            throw new DocumentFailure('key_id_invalid');
        }
    }

    private static function readKey(string $path, int $bytes): InMemory
    {
        if ($bytes < 1 || $bytes > 64) {
            throw new DocumentFailure('key_unavailable');
        }
        if (! extension_loaded('sodium')) {
            throw new DocumentFailure('crypto_unavailable');
        }
        if (preg_match('/\A[a-z][a-z0-9+.-]*:\/\//i', $path) || ! is_file($path) || ! is_readable($path)) {
            throw new DocumentFailure('key_unavailable');
        }
        $contents = @file_get_contents($path, false, null, 0, $bytes + 1);
        if (! is_string($contents) || $contents === '' || strlen($contents) !== $bytes) {
            throw new DocumentFailure('key_unavailable');
        }

        return InMemory::plainText($contents);
    }

    /** @phpstan-assert-if-true non-empty-string $value */
    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/Di', $value) === 1;
    }

    private static function epoch(mixed $value): bool
    {
        return is_int($value) && $value > 0 && $value <= 253402300799;
    }
}
