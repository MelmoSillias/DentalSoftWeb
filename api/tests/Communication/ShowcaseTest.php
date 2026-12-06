<?php

namespace App\Tests\Communication;

use App\Communication\Presentation\Api\Controller\ShowcaseController;
use App\Communication\Domain\Entity\ShowcaseMessage;
use App\Communication\Domain\Entity\ShowcaseMessageEntry;
use App\Communication\Application\Service\ShowcaseMailbox;
use App\Communication\Infrastructure\Persistence\ShowcaseEntryBackfill;
use App\IdentityAccess\Domain\Entity\User;
use App\Patient\Presentation\Api\Controller\Portal\AppreciationController;
use App\Patient\Domain\Entity\Appreciation;
use App\Patient\Domain\Entity\Patient;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ShowcaseTest extends TestCase
{
    public function testAppointmentSubjectFilter(): void
    {
        self::assertTrue(ShowcaseMailbox::isAppointmentSubject('Nouvelle demande de rendez-vous'));
        self::assertTrue(ShowcaseMailbox::isAppointmentSubject('Re: NOUVELLE DEMANDE DE RENDEZ-VOUS — Marie'));
        self::assertFalse(ShowcaseMailbox::isAppointmentSubject('Votre facture du cabinet'));
    }

    public function testReplyAttachesToTheOnlyOpenRequest(): void
    {
        $candidates = [[
            'id' => 7,
            'sender' => 'Patient@Example.org',
            'subject' => 'Nouvelle demande de rendez-vous',
            'status' => 'read',
            'rfcMessageIds' => ['<form@example.org>'],
        ]];

        self::assertSame(7, ShowcaseMailbox::matchConversation('Re: Nouvelle demande de rendez-vous', 'patient@example.org', null, $candidates));
    }

    public function testSecondAppointmentFromTheSamePatientStaysSeparate(): void
    {
        $candidates = [[
            'id' => 7,
            'sender' => 'patient@example.org',
            'subject' => 'Nouvelle demande de rendez-vous',
            'status' => 'new',
            'rfcMessageIds' => ['<form@example.org>'],
        ]];

        self::assertNull(ShowcaseMailbox::matchConversation('Nouvelle demande de rendez-vous', 'patient@example.org', null, $candidates));
    }

    public function testInReplyToAttachesEvenWhenTheRequestIsHandled(): void
    {
        $candidates = [[
            'id' => 7,
            'sender' => 'patient@example.org',
            'subject' => 'Nouvelle demande de rendez-vous',
            'status' => 'handled',
            'rfcMessageIds' => ['<form@example.org>', '<reply@cabinet.example>'],
        ]];

        self::assertSame(7, ShowcaseMailbox::matchConversation('Re: Nouvelle demande de rendez-vous', 'other@example.org', '<reply@cabinet.example>', $candidates));
        self::assertNull(ShowcaseMailbox::matchConversation('Re: Nouvelle demande de rendez-vous', 'patient@example.org', null, $candidates));
    }

    public function testAmbiguousReplySubjectsStaySeparate(): void
    {
        $candidates = [
            ['id' => 7, 'sender' => 'patient@example.org', 'subject' => 'Nouvelle demande de rendez-vous', 'status' => 'new', 'rfcMessageIds' => []],
            ['id' => 8, 'sender' => 'patient@example.org', 'subject' => 'Nouvelle demande de rendez-vous — Marie', 'status' => 'read', 'rfcMessageIds' => []],
        ];

        self::assertNull(ShowcaseMailbox::matchConversation('Re: Nouvelle demande de rendez-vous — Marie', 'patient@example.org', null, $candidates));
    }

    public function testLegacyRepliesBecomeThreadEntries(): void
    {
        $rows = ShowcaseEntryBackfill::rows(4, 'patient@example.org', 'Bonjour', '2026-11-07 08:00:00', [
            ['channel' => 'email', 'body' => 'Réponse', 'recipient' => 'patient@example.org', 'date' => '2026-11-07T09:30:00+00:00', 'delivery' => ['status' => 'accepted'], 'userId' => 9],
            ['channel' => 'fax', 'body' => 'ignoré'],
        ]);

        self::assertCount(2, $rows);
        self::assertSame('in', $rows[0]['direction']);
        self::assertSame('Bonjour', $rows[0]['body']);
        self::assertSame('2026-11-07 08:00:00', $rows[0]['occurred_at']);
        self::assertSame('out', $rows[1]['direction']);
        self::assertSame('2026-11-07 09:30:00', $rows[1]['occurred_at']);
        self::assertSame(9, $rows[1]['user_id']);
        self::assertSame(['status' => 'accepted'], $rows[1]['delivery']);
    }

    public function testOutboundEntryDoesNotMarkTheRequestHandled(): void
    {
        $message = new ShowcaseMessage();
        $message->status = 'read';
        $message->externalId = 'external';
        $message->sender = 'patient@example.org';
        $message->subject = 'Nouvelle demande de rendez-vous';
        $message->body = 'Bonjour';
        $message->receivedAt = new \DateTimeImmutable('2026-11-07T08:00:00+00:00');
        $message->rfcMessageId = '<form@example.org>';
        $entry = new ShowcaseMessageEntry();
        $entry->direction = 'out';
        $entry->channel = 'email';
        $entry->body = 'Nous vous confirmons le créneau.';
        $entry->occurredAt = new \DateTimeImmutable('2026-11-07T09:30:00+00:00');
        $entry->sender = 'contact@cabinet.example';
        $entry->recipient = 'patient@example.org';
        $entry->rfcMessageId = '<reply@cabinet.example>';
        $entry->inReplyTo = '<form@example.org>';
        $entry->delivery = ['status' => 'accepted'];
        $message->addEntry($entry);

        self::assertSame('read', $message->status);
        $exported = $message->toArray();
        self::assertArrayNotHasKey('replies', $exported);
        self::assertSame('out', $exported['entries'][0]['direction']);
        self::assertSame('<form@example.org> <reply@cabinet.example>', ShowcaseMailbox::referencesHeader(['<form@example.org>', '<reply@cabinet.example>']));
        self::assertSame('<form@example.org>', ShowcaseMailbox::replyThreading($message)['inReplyTo']);
        $followUp = new ShowcaseMessageEntry();
        $followUp->direction = 'in';
        $followUp->channel = 'email';
        $followUp->body = 'Je confirme.';
        $followUp->occurredAt = new \DateTimeImmutable('2026-11-07T10:00:00+00:00');
        $followUp->rfcMessageId = '<patient-follow-up@example.org>';
        $message->addEntry($followUp);
        $threading = ShowcaseMailbox::replyThreading($message);
        self::assertSame('<patient-follow-up@example.org>', $threading['inReplyTo']);
        self::assertSame(['<form@example.org>', '<patient-follow-up@example.org>'], $threading['inboundIds']);
        self::assertStringContainsString('<reply@cabinet.example>', (string) $threading['references']);
    }

    public function testReplyEndpointDoesNotForceHandledStatus(): void
    {
        $method = new \ReflectionMethod(ShowcaseController::class, 'reply');
        $lines = array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

        self::assertStringNotContainsString("status = 'handled'", implode('', $lines));
    }

    public function testAnonymousPublicExportNeverIncludesIdentityOrEmail(): void
    {
        $controller = (new \ReflectionClass(AppreciationController::class))->newInstanceWithoutConstructor();
        $map = new \ReflectionMethod($controller, 'mapPublicAppreciation');
        $appreciation = (new Appreciation())->setIsAnonymous(true)->setAuthorName('Identité privée')->setAuthorEmail('private@example.com');
        $public = $map->invoke($controller, $appreciation);
        self::assertNull($public['authorName']);
        self::assertArrayNotHasKey('authorEmail', $public);
        self::assertArrayNotHasKey('patientId', $public);
        self::assertArrayNotHasKey('consultationId', $public);
    }

    private function controller(EntityManagerInterface $em): ShowcaseController
    {
        $mailbox = (new \ReflectionClass(ShowcaseMailbox::class))->newInstanceWithoutConstructor();
        $controller = new ShowcaseController($em, $mailbox);
        $controller->setContainer(new Container());
        return $controller;
    }

    public function testUnreadCountUsesAllNewMessages(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('count')->with(['status' => 'new'])->willReturn(501);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('getRepository')->with(ShowcaseMessage::class)->willReturn($repository);

        $response = $this->controller($em)->unreadCount();

        self::assertSame(['count' => 501], json_decode($response->getContent(), true));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function testResetGeneratesRandomPasswordAndPersistsOnlyHash(): void
    {
        $user = (new User())->setUsername('patient.test');
        $patient = (new Patient())->setPortalUser($user);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->with(Patient::class, 12)->willReturn($patient);
        $em->expects(self::exactly(2))->method('flush');
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects(self::exactly(2))->method('hashPassword')->willReturnCallback(function ($target, $plain) use ($user) {
            self::assertSame($user, $target);
            self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $plain);
            return 'hash:'.$plain;
        });
        $controller = $this->controller($em);
        $firstResponse = $controller->resetPassword(12, $hasher);
        $first = json_decode($firstResponse->getContent(), true);
        self::assertStringContainsString('no-store', $firstResponse->headers->get('Cache-Control'));
        self::assertSame('hash:'.$first['password'], $user->getPassword());
        $second = json_decode($controller->resetPassword(12, $hasher)->getContent(), true);
        self::assertNotSame($first['password'], $second['password']);
    }

    public function testInvalidUsernameDoesNotWrite(): void
    {
        $patient = (new Patient())->setPortalUser((new User())->setUsername('original'));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturn($patient);
        $em->expects(self::never())->method('flush');
        $response = $this->controller($em)->username(12, new Request(content: json_encode(['username' => 'x'])));
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('original', $patient->getPortalUser()->getUsername());
    }
}
