#!/usr/bin/env php
<?php

declare(strict_types=1);

// Build a single-file, self-contained phel-doom PHAR.
//
// phel-doom is a Phel *application*: `phel build` emits the whole game plus the
// Phel stdlib it touches as ready-to-run PHP under out/, including the stdlib's
// (load ...) core submodules as out/phel/core/*.php siblings.
// Nothing compiles at runtime, so the archive needs only two trees:
//   out/     - compiled PHP entry point + game code + compiled stdlib
//   vendor/  - the production Phel runtime the compiled code calls into
//
// The whole vendor/ tree is bundled as-is (minus tests/docs), so the working
// tree is never mutated and the composer autoloader stays consistent. The one
// dev dependency (var-dumper, ~200 KB) rides along as harmless dead weight;
// pruning it would require regenerating a --no-dev autoloader, i.e. mutating
// vendor/. The version comes from src/core/version.phel via `phel build`;
// nothing is stamped here.
//
// Run with: php -d phar.readonly=0 build/build-phar.php [repo-root]

$root = realpath($argv[1] ?? \dirname(__DIR__));
$pharFile = $root . '/build/out/phel-doom.phar';

if (\ini_get('phar.readonly') === '1') {
    fwrite(STDERR, "Error: phar.readonly is on. Run with: php -d phar.readonly=0\n");
    exit(1);
}
if (!is_file($root . '/out/main.php')) {
    fwrite(STDERR, "Error: out/main.php missing — run `phel build` first.\n");
    exit(1);
}

@mkdir(\dirname($pharFile), 0o755, true);
@unlink($pharFile);

// Directory basenames pruned anywhere (tests/docs ship in many vendor packages).
$skipDirs = ['tests' => true, 'Tests' => true, 'test' => true, 'Test' => true,
    'docs' => true, 'doc' => true, '.github' => true];

// Path inside the PHAR => file on disk.
$collect = static function (string $dir) use ($root, $skipDirs): array {
    $filter = static function (SplFileInfo $cur) use ($skipDirs): bool {
        if ($cur->isDir()) {
            return !isset($skipDirs[$cur->getBasename()]);
        }
        // .phel sources and .map source maps are dead weight at runtime.
        $ext = strtolower($cur->getExtension());
        return $ext !== 'map' && $ext !== 'phel';
    };

    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            $filter,
        ),
    );

    $found = [];
    foreach ($it as $f) {
        if ($f->isFile()) {
            $found[substr($f->getPathname(), \strlen($root) + 1)] = $f->getPathname();
        }
    }

    return $found;
};

$files = $collect($root . '/out') + $collect($root . '/vendor');

$phar = new Phar($pharFile);
$phar->startBuffering();
// In one call: addFile() writes the whole archive again for every file, even
// while buffering, and 3,000 files then take many minutes.
$phar->buildFromIterator(new ArrayIterator($files));

$minPhp = ltrim(json_decode((string) file_get_contents($root . '/composer.json'), true)['require']['php'], '>=^~ ');

// Stub maps the PHAR and runs out/main.php, whose own require of
// ../vendor/autoload.php resolves to phar://phel-doom.phar/vendor/autoload.php.
// It checks the PHP version first, in syntax any PHP can read: Composer checks
// it too, but answers with a stack trace.
$phar->setStub(
    "#!/usr/bin/env php\n<?php\n"
    . "if (version_compare(PHP_VERSION, '$minPhp', '<')) {\n"
    . "    fwrite(STDERR, 'phel-doom needs PHP $minPhp or newer. This is PHP ' . PHP_VERSION . \".\\n\");\n"
    . "    exit(1);\n"
    . "}\n"
    . "Phar::mapPhar('phel-doom.phar');\n"
    . "require 'phar://phel-doom.phar/out/main.php';\n"
    . "__HALT_COMPILER();\n",
);

$phar->compressFiles(Phar::GZ);
$phar->setSignatureAlgorithm(Phar::SHA256);
$phar->stopBuffering();
chmod($pharFile, 0o755);

$sourceBytes = array_sum(array_map(filesize(...), $files));
printf(
    "PHAR: %d files, %.2f MB -> %.2f MB (%.0f%% smaller)\n",
    \count($files),
    $sourceBytes / 1048576,
    filesize($pharFile) / 1048576,
    (1 - filesize($pharFile) / $sourceBytes) * 100,
);
