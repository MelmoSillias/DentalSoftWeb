<?php

namespace App\Communication\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'showcase_message_entry')]
class ShowcaseMessageEntry
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ShowcaseMessage::class, inversedBy: 'entries')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ?ShowcaseMessage $message = null;

    #[ORM\Column(length: 8)]
    public string $direction;

    #[ORM\Column(length: 8)]
    public string $channel;

    #[ORM\Column(type: 'text')]
    public string $body;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $occurredAt;

    #[ORM\Column(length: 255)]
    public string $sender = '';

    #[ORM\Column(length: 255)]
    public string $recipient = '';

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    public ?string $rfcMessageId = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $inReplyTo = null;

    #[ORM\Column(length: 64, unique: true, nullable: true)]
    public ?string $externalId = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    public ?array $delivery = null;

    #[ORM\Column(nullable: true)]
    public ?int $userId = null;

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'channel' => $this->channel,
            'body' => $this->body,
            'occurredAt' => $this->occurredAt->format(DATE_ATOM),
            'sender' => $this->sender,
            'recipient' => $this->recipient,
            'delivery' => $this->delivery,
        ];
    }
}
