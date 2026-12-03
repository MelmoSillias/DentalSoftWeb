<?php

namespace App\Communication\Domain\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'showcase_message')]
class ShowcaseMessage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(length: 64, unique: true)]
    public string $externalId;
    #[ORM\Column(length: 255)]
    public string $sender;
    #[ORM\Column(length: 500)]
    public string $subject;
    #[ORM\Column(type: 'text')]
    public string $body;
    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $receivedAt;
    #[ORM\Column(length: 20)]
    public string $status = 'new';
    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: 'json')]
    public array $replies = [];
    #[ORM\Column(length: 255, unique: true, nullable: true)]
    public ?string $rfcMessageId = null;

    /** @var Collection<int, ShowcaseMessageEntry> */
    #[ORM\OneToMany(mappedBy: 'message', targetEntity: ShowcaseMessageEntry::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['occurredAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $entries;

    public function __construct()
    {
        $this->entries = new ArrayCollection();
    }

    public function addEntry(ShowcaseMessageEntry $entry): void
    {
        $entry->message = $this;
        if (!$this->entries->contains($entry)) {
            $this->entries->add($entry);
        }
    }

    /** @return list<ShowcaseMessageEntry> */
    public function orderedEntries(): array
    {
        $entries = $this->entries->toArray();
        usort($entries, static fn (ShowcaseMessageEntry $left, ShowcaseMessageEntry $right): int => [$left->occurredAt->getTimestamp(), $left->id ?? 0] <=> [$right->occurredAt->getTimestamp(), $right->id ?? 0]);

        return array_values($entries);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'sender' => $this->sender,
            'subject' => $this->subject,
            'body' => $this->body,
            'receivedAt' => $this->receivedAt->format(DATE_ATOM),
            'status' => $this->status,
            'entries' => array_map(static fn (ShowcaseMessageEntry $entry) => $entry->toArray(), $this->orderedEntries()),
        ];
    }
}
