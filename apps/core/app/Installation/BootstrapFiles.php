<?php

namespace App\Installation;

use Closure;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class BootstrapFiles
{
    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function locked(Closure $operation): mixed
    {
        $directory = $this->directory();
        $path = $directory.DIRECTORY_SEPARATOR.'bootstrap.lock';
        if (is_link($path)) {
            throw new BootstrapFailure('unsafe_private_path');
        }
        $handle = $this->openPrivate($path, 'c+b');
        if ($handle === false) {
            throw new BootstrapFailure('private_storage_unavailable');
        }
        try {
            $this->restrict($path);
            if (! flock($handle, LOCK_EX | LOCK_NB)) {
                throw new BootstrapFailure('bootstrap_busy');
            }

            return $operation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return array<string, mixed>|null */
    public function journal(): ?array
    {
        $path = $this->directory().DIRECTORY_SEPARATOR.'bootstrap.json';
        if (! file_exists($path) && ! is_link($path)) {
            return null;
        }
        if (is_link($path) || ! is_file($path) || filesize($path) > 16384) {
            throw new BootstrapFailure('unsafe_private_state');
        }
        $this->restrict($path);
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new BootstrapFailure('private_storage_unavailable');
        }
        $journal = json_decode($contents, true);
        if (! is_array($journal) || ($journal['schema'] ?? null) !== 1
            || ! is_string($journal['instance_id'] ?? null)
            || ! Str::isUuid($journal['instance_id'])
            || ! in_array($journal['phase'] ?? null, ['prepared', 'migrating', 'schema_ready', 'installed', 'interrupted'], true)
            || ! is_string($journal['key_fingerprint'] ?? null)
            || ! is_string($journal['expires_at'] ?? null)) {
            throw new BootstrapFailure('invalid_private_state');
        }

        return $journal;
    }

    /** @param array<string, mixed> $journal */
    public function store(array $journal): void
    {
        $directory = $this->directory();
        $target = $directory.DIRECTORY_SEPARATOR.'bootstrap.json';
        if (is_link($target)) {
            throw new BootstrapFailure('unsafe_private_state');
        }
        $temporary = $directory.DIRECTORY_SEPARATOR.'.bootstrap-'.Str::uuid().'.tmp';
        try {
            $this->writeExclusive($temporary, json_encode($journal, JSON_THROW_ON_ERROR)."\n");
            if (! @rename($temporary, $target)) {
                throw new BootstrapFailure('private_storage_unavailable');
            }
            $this->restrict($target);
        } finally {
            if (is_file($temporary) && ! is_link($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function publishSecret(string $path, #[\SensitiveParameter] string $secret): void
    {
        $this->validateSecretPath($path, false);
        $this->writeExclusive($path, $secret."\n");
    }

    public function readSecret(string $path): string
    {
        $this->validateSecretPath($path, true);
        if (filesize($path) > 256) {
            throw new BootstrapFailure('invalid_secret_file');
        }
        $this->restrict($path);
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new BootstrapFailure('invalid_secret_file');
        }
        $secret = trim($contents);
        if (strlen($secret) !== 64) {
            throw new BootstrapFailure('invalid_secret_file');
        }

        return $secret;
    }

    /** @return array<string, mixed> */
    public function readIdentity(string $path): array
    {
        $this->validateSecretPath($path, true);
        $this->assertPrivateParent(dirname($path));
        if (PHP_OS_FAMILY === 'Windows') {
            $this->windowsPermissions($path, 'verify');
        } elseif ((fileperms($path) & 0077) !== 0 || fileowner($path) !== fileowner(dirname($path))) {
            throw new BootstrapFailure('private_permissions_unavailable');
        }
        $stat = lstat($path);
        if ($stat === false || $stat['nlink'] !== 1 || filesize($path) > 16384 || ! is_readable($path) || ! is_file($path)) {
            throw new BootstrapFailure('invalid_identity_file');
        }
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new BootstrapFailure('invalid_identity_file');
        }
        try {
            $identity = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BootstrapFailure('invalid_identity_file');
        }
        if (! is_array($identity) || array_is_list($identity)) {
            throw new BootstrapFailure('invalid_identity_file');
        }

        return $identity;
    }

    public function privateDirectory(string $name): string
    {
        if (! in_array($name, ['sessions', 'cache'], true)) {
            throw new BootstrapFailure('unsafe_private_path');
        }
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        $this->createPrivateDirectory($path);

        return $path;
    }

    private function directory(): string
    {
        $path = config('installation.state_path');
        if (! is_string($path) || ! $this->absolute($path) || is_link($path) || $this->within($path, public_path())) {
            throw new BootstrapFailure('unsafe_private_path');
        }
        $this->safeAncestors($path);
        $this->createPrivateDirectory($path);
        $resolved = realpath($path);
        if ($resolved === false || $this->within($resolved, public_path())) {
            throw new BootstrapFailure('unsafe_private_path');
        }
        $this->assertPrivateParent($resolved);

        return $resolved;
    }

    private function validateSecretPath(string $path, bool $mustExist): void
    {
        if (! $this->absolute($path) || is_link($path) || ($mustExist ? ! is_file($path) : file_exists($path))) {
            throw new BootstrapFailure('invalid_secret_path');
        }
        $this->safeAncestors($path);
        $parent = realpath(dirname($path));
        if ($parent === false || ! is_dir($parent) || $this->within($parent, base_path())
            || ($this->repositoryRoot() !== null && $this->within($parent, $this->repositoryRoot()))) {
            throw new BootstrapFailure('invalid_secret_path');
        }
    }

    private function writeExclusive(string $path, #[\SensitiveParameter] string $contents): void
    {
        // The native creation permissions are private before another process can obtain a handle.
        $handle = $this->openPrivate($path, 'x+b');
        if ($handle === false) {
            throw new BootstrapFailure('private_storage_unavailable');
        }
        $complete = false;
        try {
            $stat = fstat($handle);
            if (PHP_OS_FAMILY !== 'Windows' && ($stat === false || ($stat['mode'] & 0077) !== 0 || $stat['uid'] !== fileowner(dirname($path)))) {
                throw new BootstrapFailure('private_permissions_unavailable');
            }
            $this->restrict($path);
            if (fwrite($handle, $contents) !== strlen($contents) || ! fflush($handle)) {
                throw new BootstrapFailure('private_storage_unavailable');
            }
            if (function_exists('fsync') && ! fsync($handle)) {
                throw new BootstrapFailure('private_storage_unavailable');
            }
            $complete = true;
        } finally {
            fclose($handle);
            if (! $complete) {
                @unlink($path);
            }
        }
    }

    private function restrict(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $mode = is_dir($path) ? 0700 : 0600;
            if (! @chmod($path, $mode) || (fileperms($path) & 0077) !== 0) {
                throw new BootstrapFailure('private_permissions_unavailable');
            }

            return;
        }
        $this->windowsPermissions($path, 'restrict');
    }

    private function windowsPermissions(string $path, string $mode): void
    {
        // Native ACL creation/checking precedes fopen; no credential enters this process.
        $script = <<<'POWERSHELL'
$ErrorActionPreference = 'Stop'
try {
    $target = $env:KAMPILO_INSTALLATION_ACL_TARGET
    $sid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User
    $mode = $env:KAMPILO_INSTALLATION_ACL_MODE
    $inheritance = [System.Security.AccessControl.InheritanceFlags]::ContainerInherit -bor [System.Security.AccessControl.InheritanceFlags]::ObjectInherit
    if ($mode -eq 'create_directory') {
        $newAcl = [System.Security.AccessControl.DirectorySecurity]::new()
        $newAcl.SetOwner($sid)
        $newAcl.SetAccessRuleProtection($true, $false)
        $newAcl.AddAccessRule([System.Security.AccessControl.FileSystemAccessRule]::new($sid, [System.Security.AccessControl.FileSystemRights]::FullControl, $inheritance, [System.Security.AccessControl.PropagationFlags]::None, [System.Security.AccessControl.AccessControlType]::Allow))
        [System.IO.Directory]::CreateDirectory($target, $newAcl) | Out-Null
    }
    $isDirectory = [System.IO.Directory]::Exists($target)
    $acl = if ($isDirectory) { [System.IO.Directory]::GetAccessControl($target) } else { [System.IO.File]::GetAccessControl($target) }
    if ($mode -eq 'restrict') {
    $acl.SetAccessRuleProtection($true, $false)
    foreach ($existing in @($acl.GetAccessRules($true, $true, [System.Security.Principal.SecurityIdentifier]))) {
        $acl.RemoveAccessRuleSpecific($existing)
    }
    $inheritance = [System.Security.AccessControl.InheritanceFlags]::ContainerInherit -bor [System.Security.AccessControl.InheritanceFlags]::ObjectInherit
    $rule = if ($isDirectory) { [System.Security.AccessControl.FileSystemAccessRule]::new($sid, [System.Security.AccessControl.FileSystemRights]::FullControl, $inheritance, [System.Security.AccessControl.PropagationFlags]::None, [System.Security.AccessControl.AccessControlType]::Allow) } else { [System.Security.AccessControl.FileSystemAccessRule]::new($sid, [System.Security.AccessControl.FileSystemRights]::FullControl, [System.Security.AccessControl.AccessControlType]::Allow) }
    $acl.AddAccessRule($rule)
    if ($isDirectory) { [System.IO.Directory]::SetAccessControl($target, $acl) } else { [System.IO.File]::SetAccessControl($target, $acl) }
    }
    $check = if ($isDirectory) { [System.IO.Directory]::GetAccessControl($target) } else { [System.IO.File]::GetAccessControl($target) }
    $rules = @($check.GetAccessRules($true, $true, [System.Security.Principal.SecurityIdentifier]))
    if ($check.GetOwner([System.Security.Principal.SecurityIdentifier]).Value -ne $sid.Value) { exit 2 }
    if (-not $check.AreAccessRulesProtected -or $rules.Count -ne 1 -or $rules[0].IdentityReference.Value -ne $sid.Value -or $rules[0].AccessControlType -ne 'Allow' -or $rules[0].FileSystemRights -ne [System.Security.AccessControl.FileSystemRights]::FullControl) { exit 2 }
    if ($isDirectory -and $rules[0].InheritanceFlags -ne $inheritance) { exit 2 }
    exit 0
} catch { exit 2 }
POWERSHELL;
        $permissions = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script], null, ['KAMPILO_INSTALLATION_ACL_TARGET' => $path, 'KAMPILO_INSTALLATION_ACL_MODE' => $mode]);
        $permissions->setTimeout(5);
        $permissions->run();
        if (! $permissions->isSuccessful()) {
            throw new BootstrapFailure('private_permissions_unavailable');
        }
    }

    /** @return resource|false */
    private function openPrivate(string $path, string $mode)
    {
        $this->assertPrivateParent(dirname($path));
        $previousMask = umask(0077);
        try {
            return @fopen($path, $mode);
        } finally {
            umask($previousMask);
        }
    }

    private function assertPrivateParent(string $directory): void
    {
        $this->safeAncestors($directory);
        if (! is_dir($directory)) {
            throw new BootstrapFailure('private_permissions_unavailable');
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $this->windowsPermissions($directory, 'verify');

            return;
        }
        clearstatcache(true, $directory);
        $permissions = fileperms($directory);
        if ($permissions === false || ($permissions & 0077) !== 0
            || (function_exists('posix_geteuid') && fileowner($directory) !== posix_geteuid())) {
            throw new BootstrapFailure('private_permissions_unavailable');
        }
    }

    private function createPrivateDirectory(string $path): void
    {
        $this->safeAncestors($path);
        if (is_dir($path)) {
            $this->assertPrivateParent($path);

            return;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $this->windowsPermissions($path, 'create_directory');

            return;
        }
        $previousMask = umask(0077);
        try {
            if (! @mkdir($path, 0700, true)) {
                throw new BootstrapFailure('private_storage_unavailable');
            }
        } finally {
            umask($previousMask);
        }
        $this->assertPrivateParent($path);
    }

    private function safeAncestors(string $path): void
    {
        $candidate = $path;
        while (true) {
            if (is_link($candidate)) {
                throw new BootstrapFailure('unsafe_private_path');
            }
            if (file_exists($candidate)) {
                $resolved = realpath($candidate);
                if ($resolved === false || $this->normalized($resolved) !== $this->normalized($candidate)) {
                    throw new BootstrapFailure('unsafe_private_path');
                }
            }
            $parent = dirname($candidate);
            if ($parent === $candidate) {
                return;
            }
            $candidate = $parent;
        }
    }

    private function repositoryRoot(): ?string
    {
        $candidate = base_path();
        while (true) {
            if (file_exists($candidate.DIRECTORY_SEPARATOR.'.git')) {
                return $candidate;
            }
            $parent = dirname($candidate);
            if ($parent === $candidate) {
                return null;
            }
            $candidate = $parent;
        }
    }

    private function absolute(string $path): bool
    {
        return preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $path) === 1;
    }

    private function normalized(string $path): string
    {
        return strtolower(str_replace('\\', '/', rtrim($path, '/\\')));
    }

    private function within(string $path, string $root): bool
    {
        $path = $this->normalized($path);
        $root = $this->normalized($root);

        return $path === $root || str_starts_with($path, $root.'/');
    }
}
