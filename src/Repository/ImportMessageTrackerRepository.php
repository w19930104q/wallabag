<?php

namespace Wallabag\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Wallabag\Entity\ImportMessageTracker;

class ImportMessageTrackerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImportMessageTracker::class);
    }

    public function findOneByUserAndHashedUrl(int $userId, string $hashedUrl): ?ImportMessageTracker
    {
        return $this->findOneBy([
            'user' => $userId,
            'hashedUrl' => $hashedUrl,
        ]);
    }

    public function hasTerminalTracker(int $userId, string $hashedUrl): bool
    {
        $result = $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.user = :userId')
            ->andWhere('t.hashedUrl = :hashedUrl')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('userId', $userId)
            ->setParameter('hashedUrl', $hashedUrl)
            ->setParameter('statuses', [ImportMessageTracker::STATUS_COMPLETED, ImportMessageTracker::STATUS_SKIPPED])
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $result > 0;
    }

    public function countByUserAndStatus(int $userId): array
    {
        $results = $this->createQueryBuilder('t')
            ->select('t.status, COUNT(t.id) as cnt')
            ->where('t.user = :userId')
            ->groupBy('t.status')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getResult();

        $counts = [
            ImportMessageTracker::STATUS_PENDING => 0,
            ImportMessageTracker::STATUS_PROCESSING => 0,
            ImportMessageTracker::STATUS_COMPLETED => 0,
            ImportMessageTracker::STATUS_SKIPPED => 0,
            ImportMessageTracker::STATUS_ERROR => 0,
        ];

        foreach ($results as $row) {
            $counts[$row['status']] = (int) $row['cnt'];
        }

        return $counts;
    }

    public function countByUser(int $userId): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.user = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
