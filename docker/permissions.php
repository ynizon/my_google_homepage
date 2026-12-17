<?php
// Gives the group of /data the right to write (g+rwX), recursively: the users of the NAS edit these files.
// In PHP: GNU chmod 9.x fails on older kernels (QNAP 5.10: "Bad address", fchmodat2 unknown).
$data = $argv[1] ?? '/data';
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($data, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
$paths = [$data];
foreach ($it as $file) {
    $paths[] = $file->getPathname();
}
$changed = 0;
foreach ($paths as $path) {
    if (is_link($path)) {
        continue;
    }
    $mode = fileperms($path) & 07777;
    $wanted = $mode | 060 | (is_dir($path) ? 010 : 0);
    if ($wanted !== $mode && @chmod($path, $wanted)) {
        $changed++;
    }
}
echo "[permissions] $changed files made group-writable in $data\n";
