<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use LogicException;
use Nowo\JoinLinkKitBundle\Application\LandingPath;
use Nowo\JoinLinkKitBundle\Application\TokenFactory;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidIssueRequestException;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkNotFoundException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ClientKey;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHint;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function hash;
use function json_encode;
use function print_r;
use function serialize;
use function str_contains;
use function str_repeat;
use function var_export;

/**
 * Value objects refuse bad input with JOIN_006; the token never leaks through casting, JSON, debug output or
 * serialisation; exceptions carry their codes and message keys.
 */
final class ValueObjectsTest extends TestCase
{
    #[Test]
    public function everyValueObjectRefusesBadInput(): void
    {
        $cases = [
            static fn (): ClientKey => new ClientKey('XYZ'),
            static fn (): TokenHash => new TokenHash('abc'),
            static fn (): TokenHint => new TokenHint('a/b!'),
            static fn (): LinkLabel => new LinkLabel(''),
            static fn (): LinkLabel => new LinkLabel(str_repeat('a', 81)),
            static fn (): LinkLabel => new LinkLabel("a\u{200B}b"),
            static fn (): GrantRole => new GrantRole('Owner'),
            static fn (): ResourceType => new ResourceType('9plan'),
            static fn (): JoinLinkId => new JoinLinkId('not-a-uuid'),
            static fn (): ActorRef => new ActorRef(' alice'),
            static fn (): ActorRef => new ActorRef("al\nice"),
            static fn (): ActorRef => new ActorRef("\xff"),
            static fn (): ResourceId => new ResourceId(''),
            static fn (): JoinToken => new JoinToken('jl1_short'),
            static fn (): JoinPreview => new JoinPreview(''),
            static fn (): JoinPreview => new JoinPreview(str_repeat('t', 121)),
            static fn (): JoinPreview => new JoinPreview('ok', subtitle: "bad\x07"),
            static fn (): JoinPreview => new JoinPreview('ok', timezone: 'Mars/Olympus'),
            static fn (): JoinPreview => new JoinPreview('ok', timezone: ''),
            static fn (): JoinPreview => new JoinPreview('ok', imagePath: 'https://evil.test/x.png'),
            static fn (): JoinPreview => new JoinPreview('ok', imagePath: '//evil.test/x.png'),
            static fn (): JoinPreview => new JoinPreview('ok', extra: ['a' => '1', 'b' => '2', 'c' => '3', 'd' => '4', 'e' => '5', 'f' => '6', 'g' => '7', 'h' => '8', 'i' => '9']),
            static fn (): JoinPreview => new JoinPreview('ok', extra: ['Bad-Key' => 'x']),
            // @phpstan-ignore argument.type (a list key is what the check refuses)
            static fn (): JoinPreview => new JoinPreview('ok', extra: [0 => 'x']),
            static fn (): JoinPreview => new JoinPreview('ok', extra: ['key' => str_repeat('v', 161)]),
        ];
        foreach ($cases as $i => $case) {
            try {
                $case();
                self::fail('accepted case ' . $i);
            } catch (InvalidValueException $e) {
                self::assertSame('JOIN_006', $e->errorCode());
            }
        }
    }

    #[Test]
    public function valueObjectsCompareAndPrintExactly(): void
    {
        self::assertSame('ab12cd34ef567890', (new ClientKey('ab12cd34ef567890'))->value);
        $hash = new TokenHash(hash('sha256', 'x'));
        self::assertTrue($hash->equals(new TokenHash(hash('sha256', 'x'))));
        self::assertFalse($hash->equals(new TokenHash(hash('sha256', 'y'))));
        self::assertSame('…AbCd', (string) new TokenHint('AbCd'));
        self::assertSame('Team', (string) new LinkLabel('Team'));
        self::assertSame('editor', (string) new GrantRole('editor'));
        self::assertSame('board', (string) new ResourceType('board'));
        $id = new JoinLinkId('01936f2a-0000-7000-8000-000000000001');
        self::assertSame($id->value, (string) $id);
        self::assertSame('alice', (string) new ActorRef('alice'));
        self::assertFalse((new ActorRef('alice'))->equals(new ActorRef('Alice')));
        self::assertSame('b1', (string) new ResourceId('b1'));
        $ref = ResourceRef::of('board', 'b1');
        self::assertSame('board:b1', $ref->key());
        self::assertFalse($ref->equals(ResourceRef::of('board', 'B1')));
        self::assertFalse($ref->equals(ResourceRef::of('plan', 'b1')));
    }

    #[Test]
    public function aTokenIsShownOnlyByReveal(): void
    {
        $token = TokenFactory::generate();
        $raw   = $token->reveal();
        self::assertMatchesRegularExpression(JoinToken::PATTERN, $raw);
        self::assertTrue(JoinToken::isWellFormed($raw));
        self::assertFalse(JoinToken::isWellFormed($raw . 'x'));
        self::assertSame(JoinToken::REDACTED, (string) $token);
        self::assertSame('"' . JoinToken::REDACTED . '"', json_encode($token));
        self::assertFalse(str_contains(print_r($token, true) . var_export($token->__debugInfo(), true), $raw));
        self::assertSame(hash('sha256', $raw), $token->hash()->hex);
        self::assertSame(substr($raw, -4), $token->hint()->value);
        self::assertNotSame($raw, TokenFactory::generate()->reveal());
        $this->expectException(LogicException::class);
        serialize($token);
    }

    #[Test]
    public function aPresentedTokenKeepsTheHashOnly(): void
    {
        $token     = TokenFactory::generate();
        $presented = PresentedToken::fromToken($token->reveal());
        self::assertTrue($presented->wellFormed);
        self::assertTrue($presented->hash?->equals($token->hash()));
        $bad = PresentedToken::fromToken('jl1_nope');
        self::assertFalse($bad->wellFormed);
        self::assertNull($bad->hash);
        self::assertTrue(PresentedToken::fromHash($token->hash())->wellFormed);
    }

    #[Test]
    public function aPreviewKeepsItsLimitedFields(): void
    {
        $preview = new JoinPreview('Ride', new DateTimeImmutable('2026-12-20 09:00'), 'Europe/Madrid', 'Easy pace', '/img/ride.png', ['level' => 'easy']);
        self::assertSame('Europe/Madrid', $preview->timezone);
        self::assertSame(['level' => 'easy'], $preview->extra);
    }

    #[Test]
    public function aSnapshotKnowsItsStatus(): void
    {
        $now  = new DateTimeImmutable('2026-12-13 10:00:00');
        $link = new JoinLinkSnapshot(new JoinLinkId('01936f2a-0000-7000-8000-000000000001'), ResourceRef::of('board', 'b1'), new GrantRole('participant'), null, new TokenHint('AbCd'), null, $now, $now->modify('+1 day'), 2, 1);
        self::assertSame(JoinLinkStatus::Active, $link->status($now));
        self::assertSame(1, $link->usesLeft());
        self::assertSame(JoinLinkStatus::Expired, $link->status($now->modify('+1 day')));
        $used = new JoinLinkSnapshot($link->id, $link->resource, $link->role, null, $link->hint, null, $now, $now->modify('+1 day'), 2, 3);
        self::assertSame(JoinLinkStatus::Exhausted, $used->status($now));
        self::assertSame(0, $used->usesLeft());
        $open = new JoinLinkSnapshot($link->id, $link->resource, $link->role, null, $link->hint, null, $now, $now->modify('+1 day'), null);
        self::assertNull($open->usesLeft());
        self::assertFalse($open->isExhausted());
    }

    #[Test]
    public function exceptionsCarryCodesAndKeys(): void
    {
        self::assertSame('join_link_kit.error.JOIN_001', (new JoinLinkNotFoundException())->messageKey());
        self::assertSame('JOIN_006', (new InvalidIssueRequestException())->errorCode());
        self::assertSame('ACCESS_002', (new AccessDeniedException(false))->errorCode());
        self::assertSame(1, (new JoinRateLimitedException(-5))->retryAfter);
        self::assertSame('RATE_001', (new JoinRateLimitedException(3))->errorCode());
        self::assertSame('refused', (new JoinRefusedException('Bad Reason'))->reason);
        self::assertSame('host.custom', (new JoinRefusedException('host.custom'))->reason);
        self::assertSame(JoinRefusedException::NOT_ELIGIBLE, (new JoinRefusedException())->reason);
    }

    #[Test]
    public function landingPathsStaySameOrigin(): void
    {
        self::assertSame('/boards/1?x=1', LandingPath::sanitize('/boards/1?x=1'));
        foreach (['//evil.test', '/\\evil.test', 'https://evil.test', 'boards', "/a\nb", ''] as $path) {
            self::assertNull(LandingPath::sanitize($path), $path);
        }
    }

    #[Test]
    public function auditRecordsFlattenToOneArray(): void
    {
        $record = new JoinLinkAuditRecord(JoinLinkAuditRecord::PURGED, null, null, null, ['links' => 3]);
        self::assertSame(['action' => 'purged', 'link_id' => null, 'resource_type' => null, 'resource_id' => null, 'actor' => null, 'links' => 3], $record->toArray());
    }
}
