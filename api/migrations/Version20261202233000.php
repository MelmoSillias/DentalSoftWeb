<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Communication\Infrastructure\Persistence\ShowcaseEntryBackfill;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fil de conversation des demandes vitrine';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE showcase_message ADD rfc_message_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_SHOWCASE_RFC ON showcase_message (rfc_message_id)');
        $this->addSql('CREATE TABLE showcase_message_entry (id INT AUTO_INCREMENT NOT NULL, message_id INT NOT NULL, direction VARCHAR(8) NOT NULL, channel VARCHAR(8) NOT NULL, body LONGTEXT NOT NULL, occurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', sender VARCHAR(255) NOT NULL, recipient VARCHAR(255) NOT NULL, rfc_message_id VARCHAR(255) DEFAULT NULL, in_reply_to VARCHAR(255) DEFAULT NULL, external_id VARCHAR(64) DEFAULT NULL, delivery JSON DEFAULT NULL, user_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_SHOWCASE_ENTRY_RFC (rfc_message_id), UNIQUE INDEX UNIQ_SHOWCASE_ENTRY_EXT (external_id), INDEX IDX_SHOWCASE_ENTRY_MESSAGE (message_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE showcase_message_entry ADD CONSTRAINT FK_SHOWCASE_ENTRY_MESSAGE FOREIGN KEY (message_id) REFERENCES showcase_message (id) ON DELETE CASCADE');
    }

    public function postUp(Schema $schema): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, sender, body, received_at, replies FROM showcase_message');
        foreach ($rows as $row) {
            $receivedAt = $row['received_at'] instanceof \DateTimeInterface ? $row['received_at']->format('Y-m-d H:i:s') : (string) $row['received_at'];
            $replies = $row['replies'];
            if (is_string($replies)) {
                $replies = json_decode($replies, true);
            }
            foreach (ShowcaseEntryBackfill::rows((int) $row['id'], (string) $row['sender'], (string) $row['body'], $receivedAt, is_array($replies) ? $replies : []) as $entry) {
                $entry['delivery'] = $entry['delivery'] === null ? null : json_encode($entry['delivery'], JSON_THROW_ON_ERROR);
                $this->connection->insert('showcase_message_entry', $entry);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE showcase_message_entry DROP FOREIGN KEY FK_SHOWCASE_ENTRY_MESSAGE');
        $this->addSql('DROP TABLE showcase_message_entry');
        $this->addSql('DROP INDEX UNIQ_SHOWCASE_RFC ON showcase_message');
        $this->addSql('ALTER TABLE showcase_message DROP rfc_message_id');
    }
}
