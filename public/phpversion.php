<?php
header('Content-Type: text/plain; charset=utf-8');
echo 'PHP ' . PHP_VERSION . PHP_EOL;
echo 'Thread Safety: ' . (ZEND_THREAD_SAFE ? 'enabled' : 'disabled') . PHP_EOL;
echo 'SAPI: ' . PHP_SAPI . PHP_EOL;
