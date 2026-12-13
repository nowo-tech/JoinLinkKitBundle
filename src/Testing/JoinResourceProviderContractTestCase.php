<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Testing;

use DateTimeImmutable;
use Nowo\JoinLinkKitBundle\Application\LandingPath;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHint;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function json_encode;
use function serialize;
use function str_contains;

use const JSON_THROW_ON_ERROR;

/**
 * The provider contract test kit (contract section 19): extend it in the host's test suite, build the provider and
 * create one resource with a member whose e-mail and name are known. The kit checks that the preview never shows them,
 * that `grant()` is idempotent and makes the joiner a member, that the landing path is same-origin, that a role above
 * what links may grant is refused, and that the provider type matches the resource.
 */
abstract class JoinResourceProviderContractTestCase extends TestCase
{
    /**
     * The provider under test.
     */
    abstract protected function provider(): JoinResourceProviderInterface;

    /**
     * A resource (created by the test) that accepts joins, with at least one member.
     */
    abstract protected function resource(): ResourceRef;

    /**
     * An issuer allowed to invite to the resource.
     */
    abstract protected function issuer(): ActorRef;

    /**
     * A user who is not yet a member of the resource.
     */
    abstract protected function newcomer(): ActorRef;

    /**
     * Texts that must never reach the preview: the test members' e-mails and names, internal notes.
     *
     * @return list<string>
     */
    abstract protected function privateTexts(): array;

    /**
     * A role a link may grant on the resource.
     */
    protected function grantableRole(): GrantRole
    {
        return new GrantRole('participant');
    }

    /**
     * A role links must never grant (null: skip the escalation check).
     */
    protected function forbiddenRole(): ?GrantRole
    {
        return new GrantRole('owner');
    }

    /**
     * The provider serves the resource's type.
     */
    #[Test]
    public function providerTypeMatchesTheResource(): void
    {
        self::assertTrue($this->provider()->type()->equals($this->resource()->type));
    }

    /**
     * The preview exists and never carries a member e-mail, a member name or another private text.
     */
    #[Test]
    public function previewHidesPrivateData(): void
    {
        $preview = $this->provider()->preview($this->resource());
        self::assertInstanceOf(JoinPreview::class, $preview);
        $rendered = serialize($preview) . json_encode([$preview->title, $preview->subtitle, $preview->extra], JSON_THROW_ON_ERROR);
        foreach ($this->privateTexts() as $text) {
            self::assertFalse(str_contains($rendered, $text), 'The preview shows private data.');
        }
    }

    /**
     * The landing path is a same-origin path.
     */
    #[Test]
    public function landingPathIsSameOrigin(): void
    {
        self::assertNotNull(LandingPath::sanitize($this->provider()->landingPath($this->resource())));
    }

    /**
     * The issuer may hand out the grantable role; links never hand out the forbidden one.
     */
    #[Test]
    public function validateGrantRefusesEscalation(): void
    {
        $provider = $this->provider();
        $provider->validateGrant($this->resource(), $this->issuer(), $this->grantableRole());
        $forbidden = $this->forbiddenRole();
        if (!$forbidden instanceof GrantRole) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->expectException(JoinRefusedException::class);
        $provider->validateGrant($this->resource(), $this->issuer(), $forbidden);
    }

    /**
     * `grant()` makes the newcomer a member; a second call changes nothing (idempotent).
     */
    #[Test]
    public function grantIsIdempotent(): void
    {
        $provider = $this->provider();
        $resource = $this->resource();
        $joiner   = $this->newcomer();
        self::assertFalse($provider->isMember($resource, $joiner));
        $link = $this->link($resource);
        self::assertSame(JoinGrantResult::Granted, $provider->grant($resource, $joiner, $this->grantableRole(), $link));
        self::assertTrue($provider->isMember($resource, $joiner));
        self::assertSame(JoinGrantResult::AlreadyMember, $provider->grant($resource, $joiner, $this->grantableRole(), $link));
        self::assertTrue($provider->isMember($resource, $joiner));
    }

    /**
     * A link snapshot for the grant calls.
     */
    protected function link(ResourceRef $resource): JoinLinkSnapshot
    {
        $now = new DateTimeImmutable('now');

        // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
        return new JoinLinkSnapshot(new JoinLinkId('01936f2a-0000-7000-8000-000000000001'), $resource, $this->grantableRole(), null, new TokenHint('AbCd'), $this->issuer(), $now, $now->modify('+1 day'), null);
    }
}
