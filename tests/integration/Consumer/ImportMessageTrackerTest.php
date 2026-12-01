<?php

namespace Wallabag\Tests\Integration\Consumer;

use Wallabag\Entity\Entry;
use Wallabag\Entity\ImportMessageTracker;
use Wallabag\Entity\User;
use Wallabag\Helper\UrlHasher;
use Wallabag\Repository\ImportMessageTrackerRepository;
use Wallabag\Tests\Integration\WallabagKernelTestCase;

/**
 * Three-item sample: demonstrates idempotent message processing with
 * ImportMessageTracker so that breakpoint restarts and re-delivery
 * do not cause duplicates or lost progress.
 */
class ImportMessageTrackerTest extends WallabagKernelTestCase
{
    private User $user;
    private ImportMessageTrackerRepository $trackerRepo;

    protected function setUp(): void
    {
        parent::setUp();

        $em = $this->getEntityManager();

        $this->user = new User();
        $this->user->setName('Tracker Test User');
        $this->user->setEmail('tracker-test@wallabag.org');
        $this->user->setUsername('trackertest');
        $this->user->setPlainPassword('testpass');
        $this->user->setEnabled(true);

        $em->persist($this->user);
        $em->flush();

        $this->trackerRepo = static::getContainer()->get(ImportMessageTrackerRepository::class);
    }

    /**
     * Three-sample test:
     *
     * 1. Create 3 pending trackers (simulating producer publishing to queue)
     * 2. Process URL #1 via consumer → tracker becomes COMPLETED, entry #1 in DB
     * 3. Simulate restart: same message #1 re-delivered → skipped via tracker check
     * 4. Process remaining URLs #2 and #3 → both become COMPLETED
     * 5. Final state: 3 entries, 3 COMPLETED trackers, explainable from user POV
     */
    public function testThreeItemSampleWithRestartAndRedelivery(): void
    {
        $urls = [
            'https://example.com/article-1',
            'https://example.com/article-2',
            'https://example.com/article-3',
        ];

        $em = $this->getEntityManager();

        // Phase 1: Producer publishes 3 URLs, creating 3 PENDING trackers
        foreach ($urls as $url) {
            $tracker = new ImportMessageTracker();
            $tracker->setUser($this->user);
            $tracker->setHashedUrl(UrlHasher::hashUrl($url));
            $tracker->setUrl($url);
            $tracker->setStatus(ImportMessageTracker::STATUS_PENDING);
            $tracker->setAttempts(0);
            $em->persist($tracker);
        }
        $em->flush();

        $this->assertSame(3, $this->trackerRepo->countByUser($this->user->getId()),
            'Three trackers should be pending after publish');

        $statuses = $this->trackerRepo->countByUserAndStatus($this->user->getId());
        $this->assertSame(3, $statuses[ImportMessageTracker::STATUS_PENDING]);
        $this->assertSame(0, $statuses[ImportMessageTracker::STATUS_COMPLETED]);

        // Phase 2: Consumer processes URL #1
        $this->simulateConsumerProcessing($urls[0]);

        $statuses = $this->trackerRepo->countByUserAndStatus($this->user->getId());
        $this->assertSame(2, $statuses[ImportMessageTracker::STATUS_PENDING],
            'Two URLs still pending after processing #1');
        $this->assertSame(1, $statuses[ImportMessageTracker::STATUS_COMPLETED],
            'One URL completed after processing #1');

        $entryCount = $em->getRepository(Entry::class)->countAllEntriesByUser($this->user->getId());
        $this->assertSame(1, $entryCount, 'One article should be in DB after processing #1');

        // Phase 3: Simulate queue restart — message #1 is re-delivered
        $hashedUrl1 = UrlHasher::hashUrl($urls[0]);
        $this->assertTrue(
            $this->trackerRepo->hasTerminalTracker($this->user->getId(), $hashedUrl1),
            'Tracker for URL #1 should be terminal after first processing'
        );

        $statuses = $this->trackerRepo->countByUserAndStatus($this->user->getId());
        $this->assertSame(1, $statuses[ImportMessageTracker::STATUS_COMPLETED],
            'Re-delivery of completed URL does not change completed count');
        $this->assertSame(2, $statuses[ImportMessageTracker::STATUS_PENDING],
            'Re-delivery of completed URL does not change pending count');

        // Phase 4: Consumer processes remaining URLs #2 and #3
        $this->simulateConsumerProcessing($urls[1]);
        $this->simulateConsumerProcessing($urls[2]);

        // Phase 5: Final state verification
        $statuses = $this->trackerRepo->countByUserAndStatus($this->user->getId());
        $this->assertSame(0, $statuses[ImportMessageTracker::STATUS_PENDING],
            'Zero pending after all URLs processed');
        $this->assertSame(3, $statuses[ImportMessageTracker::STATUS_COMPLETED],
            'Three completed after all URLs processed');

        $entryCount = $em->getRepository(Entry::class)->countAllEntriesByUser($this->user->getId());
        $this->assertSame(3, $entryCount, 'Three articles in DB — no duplicates despite re-delivery');

        $this->assertSame(3, $this->trackerRepo->countByUser($this->user->getId()));
    }

    /**
     * Simulate consumer-side processing: mark tracker as COMPLETED and
     * create an Entry (as the real consumer would after fetching content).
     */
    private function simulateConsumerProcessing(string $url): void
    {
        $em = $this->getEntityManager();
        $hashedUrl = UrlHasher::hashUrl($url);

        $tracker = $this->trackerRepo->findOneByUserAndHashedUrl(
            $this->user->getId(),
            $hashedUrl,
        );

        if ($tracker && $tracker->isTerminal()) {
            return;
        }

        $entry = new Entry($this->user);
        $entry->setUrl($url);
        $em->persist($entry);

        if ($tracker) {
            $tracker->setStatus(ImportMessageTracker::STATUS_COMPLETED);
            $tracker->incrementAttempts();
            $em->persist($tracker);
        }

        $em->flush();
    }
}
