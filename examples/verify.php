<?php

/**
 * Minimal example: verify a browser-submitted job id before fulfilling.
 *
 *   composer require filecheck/filecheck-php
 *   FILECHECK_SECRET_KEY=sk_… php examples/verify.php job_…
 */

require __DIR__ . '/../vendor/autoload.php';

$fc = new \Filecheck\FilecheckClient((string) getenv('FILECHECK_SECRET_KEY'));

$options = [];
if (getenv('FILECHECK_WORKFLOW') !== false) {
    $options['workflow_id'] = getenv('FILECHECK_WORKFLOW');
}

$result = $fc->jobs->verify($argv[1] ?? '', $options);

if ($result->ok) {
    echo "OK ({$result->state}) — safe to fulfil.\n";
} else {
    echo "NOT OK ({$result->state}, reason: {$result->reason})\n";
    exit(1);
}
