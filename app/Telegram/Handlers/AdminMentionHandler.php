<?php

declare(strict_types=1);

namespace App\Telegram\Handlers;

use Illuminate\Support\Facades\Cache;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\ParseMode;
use SergiX44\Nutgram\Telegram\Types\Chat\ChatMemberAdministrator;
use SergiX44\Nutgram\Telegram\Types\Chat\ChatMemberOwner;
use SergiX44\Nutgram\Telegram\Types\Message\Message;
use SergiX44\Nutgram\Telegram\Types\Message\ReplyParameters;
use SergiX44\Nutgram\Telegram\Types\User\User;

/**
 * Notify all group admins when a message contains "@admin" or "@admins",
 * by replying with a mention of each (non-bot, non-anonymous) admin.
 */
final readonly class AdminMentionHandler
{
    /**
     * Matches "@admin" / "@admins" as a whole word (case-insensitive),
     * so usernames like "@admin_xyz" or emails like "foo@admin.it" are ignored.
     */
    private const string TRIGGER_PATTERN = '/(?<![\w@])@admins?(?!\w)/iu';

    public function __invoke(Nutgram $bot): void
    {
        $message = $bot->message();
        $chatId = $bot->chatId();

        if (! $message instanceof Message || $chatId === null || ! $message->from instanceof User) {
            return;
        }

        if (! $message->chat->isGroup() && ! $message->chat->isSupergroup()) {
            return;
        }

        if (! $this->containsTrigger($message->text ?? $message->caption)) {
            return;
        }

        $admins = $this->getMentionableAdmins($bot, $chatId);

        if ($admins === []) {
            return;
        }

        if (! $this->acquireCooldown($chatId, $message->from->id)) {
            return;
        }

        $mentions = implode(', ', array_map($this->buildHtmlMention(...), $admins));

        $bot->sendMessage(
            text: __('telegram.messages.admin_mention', ['admins' => $mentions]),
            chat_id: $chatId,
            parse_mode: ParseMode::HTML,
            reply_parameters: ReplyParameters::make(
                message_id: $message->message_id,
                allow_sending_without_reply: true,
            ),
        );
    }

    private function containsTrigger(?string $text): bool
    {
        return $text !== null && preg_match(self::TRIGGER_PATTERN, $text) === 1;
    }

    /**
     * @return User[]
     */
    private function getMentionableAdmins(Nutgram $bot, int $chatId): array
    {
        $administrators = $bot->getChatAdministrators($chatId) ?? [];

        return collect($administrators)
            ->filter(fn (mixed $member): bool => ($member instanceof ChatMemberOwner || $member instanceof ChatMemberAdministrator)
                && ! $member->is_anonymous
                && ! $member->user->is_bot)
            ->map(fn (ChatMemberOwner|ChatMemberAdministrator $member): User => $member->user)
            ->values()
            ->all();
    }

    /**
     * Returns true if the user is allowed to trigger a notification now,
     * and starts the cooldown period.
     */
    private function acquireCooldown(int $chatId, int $userId): bool
    {
        $seconds = config()->integer('bot.admin_mention.cooldown_seconds');

        if ($seconds <= 0) {
            return true;
        }

        return Cache::add("admin_mention:{$chatId}:{$userId}", true, $seconds);
    }

    /**
     * Prefer a plain "@username" mention, the same kind of tag a user would
     * write, so clients flag it as an unread mention in the chat list
     * (tg://user links sent by bots may not be); fall back to a tg://user
     * link for admins without a username.
     */
    private function buildHtmlMention(User $user): string
    {
        if ($user->username !== null && $user->username !== '') {
            return '@'.htmlspecialchars($user->username, ENT_QUOTES | ENT_HTML5);
        }

        $name = htmlspecialchars($user->first_name, ENT_QUOTES | ENT_HTML5);

        return "<a href=\"tg://user?id={$user->id}\">{$name}</a>";
    }
}
