<?php

declare(strict_types=1);

// A response that claims to be gzip and is not: the origin's fault, not ours.
\header('Content-Encoding: gzip');
echo 'not gzip at all';
