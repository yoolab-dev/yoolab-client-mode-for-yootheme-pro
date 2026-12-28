<?php

declare(strict_types=1);

use ClientMode\Access;

it('opens only the routes the editor needs', function (string $method, string $path, Access $access) {
    expect(Access::forRoute($method, $path))->toBe($access);
})->with([
    ['GET', '/customizer', Access::Allow],
    ['POST', '/customizer', Access::Refuse],
    ['POST', '/page', Access::Save],
    ['GET', '/page', Access::Refuse],
    ['GET', '/builder/pages', Access::Pages],
    ['GET', '/builder/library', Access::EmptyList],
    ['POST', '/builder/library', Access::Refuse],
    ['GET', '/builder/schema', Access::EmptyList],
    ['GET', '/finder', Access::Refuse],
    ['POST', '/import', Access::Refuse],
    ['GET', '/some/new/route', Access::Refuse],
]);

it('does not lose a rule to a different spelling of the path', function () {
    expect(Access::forRoute('post', 'page/'))->toBe(Access::Save);
});

it('takes extra routes by method and path', function () {
    expect(Access::forRoute('GET', '/finder', ['GET /finder']))->toBe(Access::Allow)
        ->and(Access::forRoute('POST', '/finder', ['GET /finder']))->toBe(Access::Refuse);
});
