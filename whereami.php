<?php
header('Content-Type: text/plain; charset=utf-8');
echo "DIR: ". __DIR__ . PHP_EOL;
echo "FILE: ". __FILE__ . PHP_EOL;
echo "DOCUMENT_ROOT: ". ($_SERVER['DOCUMENT_ROOT'] ?? '') . PHP_EOL;
