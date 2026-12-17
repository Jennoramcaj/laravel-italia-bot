<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\ChatType;
use SergiX44\Nutgram\Telegram\Types\Chat\Chat;
use SergiX44\Nutgram\Telegram\Types\User\User;
use SergiX44\Nutgram\Testing\FakeNutgram;
use Tests\Fixtures\Helpers\BotHelper;

/**
 * @return array<string, mixed>
 */
function adminMember(User $user, string $status = 'administrator', bool $isAnonymous = false): array
{
    return [
        ...BotHelper::mockAdminResponse($user)[0],
        'status' => $status,
        'is_anonymous' => $isAnonymous,
    ];
}

function hearAdminMention(FakeNutgram $bot, string $text, ?Chat $chat = null, ?User $sender = null): FakeNutgram
{
    return $bot->setCommonUser($sender ?? BotHelper::makeUser(id: 1, firstName: 'Giovanni'))
        ->setCommonChat($chat ?? BotHelper::makeChat())
        ->hearMessage([
            'message_id' => 321,
            'text' => $text,
        ]);
}

beforeEach(function (): void {
    config()->set('bot.admin_mention.enabled', true);
    config()->set('bot.admin_mention.cooldown_seconds', 60);
    Cache::flush();
});

describe('when a message contains @admin', function (): void {
    it('replies mentioning all the admins', function (string $text): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        $mario = BotHelper::makeUser(id: 10, firstName: 'Mario', username: 'mario');
        $luigi = BotHelper::makeUser(id: 20, firstName: 'Luigi', username: 'luigi');

        hearAdminMention($bot, $text)
            ->willReceive(result: [adminMember($mario, 'creator'), adminMember($luigi)])
            ->reply()
            ->assertReply('sendMessage', [
                'chat_id' => 123,
                'parse_mode' => 'HTML',
                'text' => '🚨 Segnalazione per gli admin: @mario, @luigi',
                'reply_parameters' => ['message_id' => 321, 'allow_sending_without_reply' => true],
            ], 1);
    })->with([
        '@admin bannate questo utente',
        'bannate questo utente @admin',
        'ehi @ADMIN guardate qui',
        '@admins aiuto!',
        '@admin, spam qui',
    ]);

    it('also works with media captions', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        $bot->setCommonUser(BotHelper::makeUser())
            ->setCommonChat(BotHelper::makeChat())
            ->hearMessage([
                'message_id' => 321,
                'caption' => '@admin guardate questa foto',
                'photo' => [['file_id' => 'abc', 'file_unique_id' => 'abc', 'width' => 1, 'height' => 1]],
            ])
            ->willReceive(result: [adminMember(BotHelper::makeUser(id: 10))])
            ->reply()
            ->assertCalled('sendMessage');
    });

    it('works in supergroups', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin', Chat::make(id: 123, type: ChatType::SUPERGROUP))
            ->willReceive(result: [adminMember(BotHelper::makeUser(id: 10))])
            ->reply()
            ->assertCalled('sendMessage');
    });

    it('excludes bots and anonymous admins', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin')
            ->willReceive(result: [
                adminMember(BotHelper::makeUser(id: 10, firstName: 'Mario', username: 'mario')),
                adminMember(BotHelper::makeBotUser()),
                adminMember(BotHelper::makeUser(id: 30, firstName: 'Anonimo'), isAnonymous: true),
            ])
            ->reply()
            ->assertReply('sendMessage', [
                'text' => '🚨 Segnalazione per gli admin: @mario',
            ], 1);
    });

    it('falls back to a tg://user link for admins without a username', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin')
            ->willReceive(result: [
                adminMember(BotHelper::makeUser(id: 10, firstName: 'Mario', username: 'mario')),
                adminMember(User::make(id: 20, is_bot: false, first_name: 'Luigi')),
            ])
            ->reply()
            ->assertReply('sendMessage', [
                'text' => '🚨 Segnalazione per gli admin: @mario, <a href="tg://user?id=20">Luigi</a>',
            ], 1);
    });

    it('escapes admin names for HTML', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin')
            ->willReceive(result: [adminMember(User::make(id: 10, is_bot: false, first_name: 'Tom & <Jerry>'))])
            ->reply()
            ->assertReply('sendMessage', [
                'text' => '🚨 Segnalazione per gli admin: <a href="tg://user?id=10">Tom &amp; &lt;Jerry&gt;</a>',
            ], 1);
    });

    it('does nothing when there are no mentionable admins', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin')
            ->willReceive(result: [adminMember(BotHelper::makeBotUser())])
            ->reply()
            ->assertCalled('sendMessage', times: 0);
    });
});

describe('when a message does not contain the @admin trigger', function (): void {
    it('does nothing', function (string $text): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, $text)
            ->reply()
            ->assertNoReply();
    })->with([
        'ciao a tutti',
        'admin senza chiocciola',
        '@admin_xyz è un utente',
        '@administrator',
        'scrivi a info@admin.it',
    ]);
});

describe('cooldown', function (): void {
    it('notifies only once per user within the cooldown period', function (): void {
        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin')
            ->willReceive(result: [adminMember(BotHelper::makeUser(id: 10))])
            ->reply()
            ->assertCalled('sendMessage');

        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin di nuovo')
            ->willReceive(result: [adminMember(BotHelper::makeUser(id: 10))])
            ->reply()
            ->assertCalled('sendMessage', times: 0);
    });

    it('does not block other users', function (): void {
        Cache::add('admin_mention:123:1', true, 60);

        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin', sender: BotHelper::makeUser(id: 2))
            ->willReceive(result: [adminMember(BotHelper::makeUser(id: 10))])
            ->reply()
            ->assertCalled('sendMessage');
    });

    it('has no limit when cooldown is 0', function (): void {
        config()->set('bot.admin_mention.cooldown_seconds', 0);
        Cache::add('admin_mention:123:1', true, 60);

        /** @var FakeNutgram $bot */
        $bot = resolve(Nutgram::class);

        hearAdminMention($bot, '@admin')
            ->willReceive(result: [adminMember(BotHelper::makeUser(id: 10))])
            ->reply()
            ->assertCalled('sendMessage');
    });
});

it('ignores @admin in private chats', function (): void {
    /** @var FakeNutgram $bot */
    $bot = resolve(Nutgram::class);

    hearAdminMention($bot, '@admin', Chat::make(id: 1, type: ChatType::PRIVATE))
        ->reply()
        ->assertNoReply();
});
