<?php

declare(strict_types=1);

use Tests\Fixtures\Helpers\BotHelper;

describe('buildUserMention', function (): void {
    it('builds a MarkdownV2 mention', function (string $firstName, string $expected): void {
        $user = BotHelper::makeUser(id: 42, firstName: $firstName);

        expect(buildUserMention($user))->toBe($expected);
    })->with([
        'plain name' => ['Mario', '[Mario](tg://user?id=42)'],
        'dots' => ['Mario J.', '[Mario J\.](tg://user?id=42)'],
        'reserved chars' => ['Anna-Maria (Dev)!', '[Anna\-Maria \(Dev\)\!](tg://user?id=42)'],
        'brackets and underscores' => ['[_*bold*_]', '[\[\_\*bold\*\_\]](tg://user?id=42)'],
        'backslash' => ['a\\b', '[a\\\\b](tg://user?id=42)'],
        'accents and emoji' => ['Niccolò 🚀', '[Niccolò 🚀](tg://user?id=42)'],
    ]);
});
