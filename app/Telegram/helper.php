<?php

declare(strict_types=1);

use SergiX44\Nutgram\Telegram\Types\User\User;

if (! function_exists('escapeMarkdownV2')) {
    /**
     * Escape all the characters reserved by Telegram's MarkdownV2.
     *
     * @see https://core.telegram.org/bots/api#markdownv2-style
     */
    function escapeMarkdownV2(string $text): string
    {
        return (string) preg_replace('/([_*\[\]()~`>#+\-=|{}.!\\\\])/', '\\\\$1', $text);
    }
}

if (! function_exists('buildUserMention')) {
    /**
     * Build a MarkdownV2 mention of the given user (notifies them even without a username).
     */
    function buildUserMention(User $user): string
    {
        $firstName = escapeMarkdownV2($user->first_name);

        return "[{$firstName}](tg://user?id={$user->id})";
    }
}
