<?php

namespace Wallabag\Consumer;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\BrowserKit\HttpBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Wallabag\Entity\Entry;
use Wallabag\Event\EntrySavedEvent;
use Wallabag\Import\AbstractImport;
use Wallabag\Helper\UrlHasher;
use Wallabag\Repository\UserRepository;
use Wallabag\Repository\ImportMessageTrackerRepository;

abstract class AbstractConsumer
{
    private ?int $browserUserId = null;

    public function __construct(
        protected EntityManagerInterface $em,
        protected UserRepository $userRepository,
        protected AbstractImport $import,
        protected EventDispatcherInterface $eventDispatcher,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly HttpBrowser $browser,
        protected ?LoggerInterface $logger = null,
        protected ?ImportMessageTrackerRepository $trackerRepository = null,
    ) {
        $this->logger = $logger ?: new NullLogger();
    }

    /**
     * Handle a message and save it.
     *
     * @param string $body Message from the queue (in json)
     *
     * @return bool
     */
    protected function handleMessage($body)
    {
        $storedEntry = json_decode($body, true);

        // Idempotency: check if this message was already processed to completion.
        // This prevents duplicate processing when messages are re-delivered after
        // a queue restart (e.g. Redis snapshot restoration).
        if ($this->trackerRepository && !empty($storedEntry['url'])) {
            $hashedUrl = UrlHasher::hashUrl($storedEntry['url']);
            $terminal = $this->trackerRepository->hasTerminalTracker(
                $storedEntry['userId'],
                $hashedUrl,
            );

            if ($terminal) {
                $this->logger->info('Message already processed, skipping.', [
                    'url' => $storedEntry['url'],
                    'userId' => $storedEntry['userId'],
                ]);

                return true;
            }
        }

        $user = $this->userRepository->find($storedEntry['userId']);

        // no user? Drop message
        if (null === $user) {
            $this->logger->warning('Unable to retrieve user', ['entry' => $storedEntry]);

            // return true to skip message
            return true;
        }

        // Website credentials are resolved through the security context.
        $previousToken = $this->tokenStorage->getToken();

        // Keep the website session between messages of the same user, never share it with another one.
        if ($this->browserUserId !== $user->getId()) {
            $this->browser->restart();
            $this->browserUserId = $user->getId();
        }
        $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        try {
            $this->import->setUser($user);

            if (false === $this->import->validateEntry($storedEntry)) {
                $this->logger->warning('Entry is invalid', ['entry' => $storedEntry]);

                // return true to skip message
                return true;
            }

            $entry = $this->import->parseEntry($storedEntry);

            if (null === $entry) {
                $this->logger->warning('Entry already exists', ['entry' => $storedEntry]);

                // Mark tracker as skipped if it exists.
                if ($this->trackerRepository && !empty($storedEntry['url'])) {
                    $hashedUrl = UrlHasher::hashUrl($storedEntry['url']);
                    $tracker = $this->trackerRepository->findOneByUserAndHashedUrl(
                        $storedEntry['userId'],
                        $hashedUrl,
                    );

                    if ($tracker) {
                        $tracker->setStatus(\Wallabag\Entity\ImportMessageTracker::STATUS_SKIPPED);
                        $tracker->incrementAttempts();
                        $this->em->persist($tracker);
                        $this->em->flush();
                    }
                }

                // return true to skip message
                return true;
            }

            try {
                $this->em->flush();

                // entry saved, dispatch event about it!
                $this->eventDispatcher->dispatch(new EntrySavedEvent($entry), EntrySavedEvent::NAME);

                $this->em->clear();
            } catch (\Exception $e) {
                $this->logger->warning('Unable to save entry', ['entry' => $storedEntry, 'exception' => $e]);

                return false;
            }

            // Mark tracker as completed.
            if ($this->trackerRepository && !empty($storedEntry['url'])) {
                $hashedUrl = UrlHasher::hashUrl($storedEntry['url']);
                $tracker = $this->trackerRepository->findOneByUserAndHashedUrl(
                    $storedEntry['userId'],
                    $hashedUrl,
                );

                if ($tracker) {
                    $tracker->setStatus(\Wallabag\Entity\ImportMessageTracker::STATUS_COMPLETED);
                    $tracker->incrementAttempts();
                    $this->em->persist($tracker);
                    $this->em->flush();
                }
            }

            $this->logger->info('Content with url imported! (' . $entry->getUrl() . ')');

            return true;
        } finally {
            $this->tokenStorage->setToken($previousToken);
        }
    }
}
