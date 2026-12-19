<?php

// Measure only the files distributed in a production package, including older releases.
$zip = new ZipArchive();
if (
    $argc !== 2 || true !== $zip->open($argv[1], ZipArchive::RDONLY)
    || false === $zip->locateName('MultiCompany/facturascripts.ini')
) {
    fwrite(STDERR, "Usage: php bin/metrics.php dist/MultiCompany-X.zip\n");
    exit(1);
}

$metrics = [
    'php_files' => 0, 'php_lines' => 0, 'js_lines' => 0, 'model_overrides' => 0, 'library_overrides' => 0,
    'controller_extensions' => 0, 'tables' => 0, 'public_lib_methods' => 0, 'zip_bytes' => filesize($argv[1]),
];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if (str_starts_with($name, 'MultiCompany/Table/') && str_ends_with($name, '.xml')) {
        $metrics['tables']++;
    }
    if (!preg_match('~^MultiCompany/(.+)\.(php|js)$~', $name, $match)) {
        continue;
    }
    $source = $zip->getFromIndex($i);
    $metrics[$match[2] . '_lines'] += substr_count($source, "\n") + (int)!str_ends_with($source, "\n");
    if ('php' !== $match[2]) {
        continue;
    }
    $metrics['php_files']++;
    $metrics['controller_extensions'] += (int)str_starts_with($match[1], 'Extension/Controller/');
    if (str_starts_with($match[1], 'Lib/')) {
        $metrics['public_lib_methods'] += preg_match_all('/^\s*public (?:static )?function /m', $source);
    }
    if (preg_match('~^use FacturaScripts\\\\Core\\\\(Model|Lib)\\\\.+ as Core\w+;~m', $source, $base)) {
        $metrics['Model' === $base[1] ? 'model_overrides' : 'library_overrides']++;
    }
}
echo json_encode($metrics, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
