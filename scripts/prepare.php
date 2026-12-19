<?php

declare(strict_types=1);

// Inspect a ZIP before Composer sees it. The output folder must be a new, empty consumer project.
[$script, $file, $root, $version] = $argv;
$archive = new ZipArchive();
if (
    $archive->open($file, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true
    || !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version)
    || !is_dir($root) || count(scandir($root)) !== 2
) {
    throw new RuntimeException('Invalid archive, version or destination.');
}

$seen = [];
for ($index = 0; $index < $archive->numFiles; ++$index) {
    $path = $archive->getNameIndex($index);
    if (
        isset($seen[$path])
        || !preg_match(
            '#\A(?:composer\.json|LICENSE|[A-Z_]+\.md|(?:src|examples)/(?:[A-Za-z]+/)*(?:[A-Za-z0-9_]+\.php)?)\z#',
            $path,
        )
    ) {
        throw new RuntimeException('Unexpected archive entry.');
    }
    $seen[$path] = true;
    $archive->getExternalAttributesIndex($index, $system, $attributes);
    if (($attributes >> 16 & 0170000) === 0120000) {
        throw new RuntimeException('Symbolic links are forbidden in release archives.');
    }
    if (!str_ends_with($path, '/')) {
        $contents = $archive->getFromIndex($index);
        if (!is_string($contents) || !is_file($path) || $contents !== file_get_contents($path)) {
            throw new RuntimeException('Archive does not match the reviewed files.');
        }
    }
}
foreach (['composer.json', 'LICENSE', 'README.md', 'CHANGELOG.md', 'src/Client.php', 'examples/demo.php'] as $name) {
    if (!isset($seen[$name])) {
        throw new RuntimeException('A required release file is missing.');
    }
}
foreach (['src', 'examples'] as $folder) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder));
    foreach ($files as $item) {
        if ($item->isFile() && !isset($seen[str_replace('\\', '/', $item->getPathname())])) {
            throw new RuntimeException('Missing source file in release archive.');
        }
    }
}

$package = json_decode($archive->getFromName('composer.json'), true, flags: JSON_THROW_ON_ERROR);
$archive->close();
if (
    $package['name'] !== 'avatcado/avatcado'
    || $package['type'] !== 'library'
    || isset($package['repositories']) || isset($package['version'])
    || $package['autoload'] !== ['psr-4' => ['Avatcado\\' => 'src/']]
) {
    throw new RuntimeException('Unexpected release manifest.');
}
$package['version'] = $version;
$package['dist'] = ['type' => 'zip', 'url' => 'file://' . realpath($file), 'shasum' => sha1_file($file)];
$requires = [$package['name'] => $version];
$repositories = [['type' => 'package', 'package' => $package]];
if (($argv[4] ?? '') === '--frameworks') {
    $requires += [
        'illuminate/container' => '^12.0 || ^13.0',
        'symfony/dependency-injection' => '^7.4 || ^8.0',
    ];
} else {
    $repositories[] = ['packagist.org' => false];
}
$manifest = [
    'name' => 'example/avatcado-consumer',
    'require' => $requires,
    'repositories' => $repositories,
    'config' => ['allow-plugins' => false],
];
file_put_contents($root . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
