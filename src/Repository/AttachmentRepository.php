<?php

namespace App\Repository;

use App\Entity\Attachment;
use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Attachment>
 */
class AttachmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Attachment::class);
    }

    /**
     * Trouve toutes les pièces jointes d'un ticket
     *
     * @param Ticket $ticket
     * @return Attachment[]
     */
    public function findByTicket(Ticket $ticket): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('a.uploadedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve toutes les pièces jointes uploadées par un utilisateur
     *
     * @param User $user
     * @return Attachment[]
     */
    public function findByUploader(User $user): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.uploadedBy = :user')
            ->setParameter('user', $user)
            ->orderBy('a.uploadedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les pièces jointes d'un ticket
     *
     * @param Ticket $ticket
     * @return int
     */
    public function countByTicket(Ticket $ticket): int
    {
        return $this->count(['ticket' => $ticket]);
    }

    /**
     * Calcule la taille totale des fichiers d'un ticket
     *
     * @param Ticket $ticket
     * @return int Taille en octets
     */
    public function getTotalSizeByTicket(Ticket $ticket): int
    {
        $result = $this->createQueryBuilder('a')
            ->select('SUM(a.fileSize)')
            ->where('a.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? (int) $result : 0;
    }

    /**
     * Calcule la taille totale de tous les fichiers
     *
     * @return int Taille en octets
     */
    public function getTotalSize(): int
    {
        $result = $this->createQueryBuilder('a')
            ->select('SUM(a.fileSize)')
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? (int) $result : 0;
    }

    /**
     * Trouve les fichiers les plus volumineux
     *
     * @param int $limit
     * @return Attachment[]
     */
    public function findLargest(int $limit = 10): array
    {
        return $this->createQueryBuilder('a')
            ->orderBy('a.fileSize', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les pièces jointes par type MIME
     *
     * @param string $mimeType
     * @return Attachment[]
     */
    public function findByMimeType(string $mimeType): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.mimeType = :mimeType')
            ->setParameter('mimeType', $mimeType)
            ->orderBy('a.uploadedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les pièces jointes récentes
     *
     * @param int $limit
     * @return Attachment[]
     */
    public function findRecent(int $limit = 10): array
    {
        return $this->createQueryBuilder('a')
            ->orderBy('a.uploadedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques par type de fichier
     *
     * @return array
     */
    public function getStatisticsByMimeType(): array
    {
        return $this->createQueryBuilder('a')
            ->select(
                'a.mimeType',
                'COUNT(a.id) as count',
                'SUM(a.fileSize) as totalSize'
            )
            ->groupBy('a.mimeType')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les pièces jointes uploadées aujourd'hui
     *
     * @return Attachment[]
     */
    public function findUploadedToday(): array
    {
        $today = new \DateTime('today');

        return $this->createQueryBuilder('a')
            ->where('a.uploadedAt >= :today')
            ->setParameter('today', $today)
            ->orderBy('a.uploadedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les fichiers orphelins (tickets supprimés mais fichiers restants)
     * Note: Nécessite une configuration cascade appropriée pour éviter ce cas
     *
     * @return Attachment[]
     */
    public function findOrphaned(): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin('a.ticket', 't')
            ->where('t.id IS NULL')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les fichiers uploadés par utilisateur
     *
     * @param User $user
     * @return int
     */
    public function countByUploader(User $user): int
    {
        return $this->count(['uploadedBy' => $user]);
    }

    /**
     * Trouve les fichiers d'une certaine période
     *
     * @param \DateTimeInterface $startDate
     * @param \DateTimeInterface $endDate
     * @return Attachment[]
     */
    public function findBetweenDates(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.uploadedAt >= :startDate')
            ->andWhere('a.uploadedAt <= :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->orderBy('a.uploadedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche de fichiers par nom
     *
     * @param string $query
     * @return Attachment[]
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.originalFilename LIKE :query')
            ->orWhere('a.filename LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('a.uploadedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}