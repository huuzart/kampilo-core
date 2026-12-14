<?php

$contents = @file_get_contents(dirname(__DIR__).DIRECTORY_SEPARATOR.'version.json', false, null, 0, 2049);

if ($contents === false || strlen($contents) > 2048) {
    throw new RuntimeException('INVALID_VERSION_METADATA');
}

try {
    $release = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    throw new RuntimeException('INVALID_VERSION_METADATA');
}

if (! is_array($release)) {
    throw new RuntimeException('INVALID_VERSION_METADATA');
}

$keys = array_keys($release);
sort($keys);
$productVersion = '/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-(?:alpha|beta|rc)\.(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*))*)?\z/';

if ($keys !== ['apiMajor', 'application', 'commit', 'version']
    || $release['application'] !== 'core'
    || ! is_string($release['version'])
    || preg_match($productVersion, $release['version']) !== 1
    || $release['apiMajor'] !== 1
    || ($release['commit'] !== null && (! is_string($release['commit']) || preg_match('/\A[a-f0-9]{40}\z/', $release['commit']) !== 1))) {
    throw new RuntimeException('INVALID_VERSION_METADATA');
}

return $release;
