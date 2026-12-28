<?php

declare(strict_types=1);

use ClientMode\LayoutGuard;

/** The log lines written for a rebuilt save that YOOtheme answered like this. */
function saveLog(string $answer): string
{
    $file = (string) tempnam(sys_get_temp_dir(), 'cm');
    $log = ini_set('error_log', $file);
    (new ReflectionProperty(LayoutGuard::class, 'save'))->setValue(null, ['page' => 7, 'user' => 2, 'context' => 'save', 'changed' => 1]);
    LayoutGuard::logSave($answer);
    LayoutGuard::logSave('{"id":7}'); // the same save is never logged twice
    ini_set('error_log', (string) $log);
    $lines = (string) file_get_contents($file);
    unlink($file);

    return $lines;
}

it('logs a save once YOOtheme has stored it', function () {
    expect(substr_count(saveLog('{"id":7,"collision":{}}'), '"client_save"'))->toBe(1);
});

it('logs no save that YOOtheme did not store', function (string $answer) {
    expect(saveLog($answer))->toBe('');
})->with(['newer version' => ['{"hasCollision":true,"collision":{}}'], 'no JSON' => ['<p>Error</p>'], 'empty' => ['']]);
