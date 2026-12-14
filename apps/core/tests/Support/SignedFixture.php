<?php

namespace Tests\Support;

use Kampilo\Contracts\Licensing\SignedDocuments;
use ReflectionMethod;

// Independent test issuer with disposable keys. Excluded from the distribution.
final class SignedFixture
{
    public static function issue(array $data, string $path, string $kid): string
    {
        if (! app()->runningUnitTests() || PHP_SAPI !== 'cli' || dirname($path) !== sys_get_temp_dir()) {
            throw new \LogicException('Expected an ephemeral test key');
        }
        (new ReflectionMethod(SignedDocuments::class, 'assertPayload'))->invoke(null, $data);
        $encode = static fn (string $input): string => rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
        $header = ['typ' => 'kampilo-control+jwt', 'alg' => 'EdDSA', 'kid' => $kid];
        $claims = [
            'iss' => 'kampilo-control', 'aud' => [$data['instance_id']],
            'iat' => $data['issued_at'], 'nbf' => $data['issued_at'],
            'exp' => $data['document_type'] === 'entitlement' ? $data['grace_until'] : $data['valid_until'],
            'document' => $data,
        ];
        $message = $encode(json_encode($header, JSON_THROW_ON_ERROR)).'.'.$encode(json_encode($claims, JSON_THROW_ON_ERROR));

        return $message.'.'.$encode(sodium_crypto_sign_detached($message, file_get_contents($path)));
    }
}
