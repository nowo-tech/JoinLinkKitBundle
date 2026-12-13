<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;

/**
 * An opaque reference to one host resource: type + id. The bundle never loads host entities.
 */
final readonly class ResourceRef
{
    /**
     * Builds the reference.
     */
    public function __construct(public ResourceType $type, public ResourceId $id)
    {
    }

    /**
     * Builds the reference from strings.
     *
     * @throws InvalidValueException
     */
    public static function of(string $type, string $id): self
    {
        return new self(new ResourceType($type), new ResourceId($id));
    }

    /**
     * `type:id`, for logs and limiter keys (never shown to anonymous viewers).
     */
    public function key(): string
    {
        return $this->type->value . ':' . $this->id->value;
    }

    /**
     * Byte-exact equality of type and id.
     */
    public function equals(self $other): bool
    {
        return $this->type->equals($other->type) && $this->id->equals($other->id);
    }
}
