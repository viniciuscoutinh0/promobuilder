<?php

declare(strict_types=1);

use App\Enums\EmailVariableType;

it('accepts only values of its type', function (EmailVariableType $type, mixed $value, bool $accepted): void {
    expect($type->accepts($value))->toBe($accepted);
})->with([
    [EmailVariableType::String, 'Ana', true],
    [EmailVariableType::String, 12, false],
    [EmailVariableType::String, str_repeat('a', EmailVariableType::MAX_LENGTH + 1), false],
    [EmailVariableType::Number, 12, true],
    [EmailVariableType::Number, 12.5, true],
    [EmailVariableType::Number, '12', false],
    [EmailVariableType::Number, INF, false],
    [EmailVariableType::Url, 'https://apps.promofarma.int/x', true],
    [EmailVariableType::Url, 'http://x.int', true],
    [EmailVariableType::Url, 'javascript:alert(1)', false],
    [EmailVariableType::Url, 'ftp://x.int', false],
    [EmailVariableType::Url, 'não é url', false],
]);
