<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Trouve tous les utilisateurs ayant un rôle spécifique
     *
     * @param string $role Le rôle recherché (ex: ROLE_TECHNICIAN)
     * @return User[]
     */
    public function findByRole(string $role): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%"' . $role . '"%')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve tous les techniciens actifs
     *
     * @return User[]
     */
    public function findActiveTechnicians(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.roles LIKE :role')
            ->andWhere('u.isActive = :active')
            ->setParameter('role', '%"ROLE_TECHNICIAN"%')
            ->setParameter('active', true)
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve le technicien ayant le moins de tickets en cours
     * Utile pour l'assignation automatique
     *
     * @return User|null
     */
    public function findLeastBusyTechnician(): ?User
    {
        $result = $this->createQueryBuilder('u')
            ->select('u', 'COUNT(t.id) as HIDDEN ticketCount')
            ->leftJoin('u.assignedTickets', 't', 'WITH', 't.status NOT IN (:closedStatuses)')
            ->where('u.roles LIKE :role')
            ->andWhere('u.isActive = :active')
            ->setParameter('role', '%"ROLE_TECHNICIAN"%')
            ->setParameter('active', true)
            ->setParameter('closedStatuses', ['Résolu', 'Fermé'])
            ->groupBy('u.id')
            ->orderBy('ticketCount', 'ASC')
            ->addOrderBy('u.lastName', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result;
    }

    /**
     * Recherche d'utilisateurs par nom, prénom ou email
     *
     * @param string $query
     * @return User[]
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.firstName LIKE :query')
            ->orWhere('u.lastName LIKE :query')
            ->orWhere('u.email LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte le nombre d'utilisateurs par rôle
     *
     * @return array
     */
    public function countByRole(): array
    {
        $users = $this->findAll();
        
        $counts = [
            'ROLE_USER' => 0,
            'ROLE_TECHNICIAN' => 0,
            'ROLE_ADMIN' => 0,
        ];

        foreach ($users as $user) {
            $roles = $user->getRoles();
            
            if (in_array('ROLE_ADMIN', $roles)) {
                $counts['ROLE_ADMIN']++;
            } elseif (in_array('ROLE_TECHNICIAN', $roles)) {
                $counts['ROLE_TECHNICIAN']++;
            } else {
                $counts['ROLE_USER']++;
            }
        }

        return $counts;
    }

    /**
     * Trouve les utilisateurs actifs
     *
     * @return User[]
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les utilisateurs inactifs
     *
     * @return User[]
     */
    public function findInactive(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.isActive = :active')
            ->setParameter('active', false)
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des techniciens avec nombre de tickets assignés et résolus
     *
     * @return array
     */
    public function getTechnicianStatistics(): array
    {
        return $this->createQueryBuilder('u')
            ->select(
                'u.id',
                'u.firstName',
                'u.lastName',
                'u.email',
                'COUNT(DISTINCT t.id) as totalTickets',
                'SUM(CASE WHEN t.status = :resolved THEN 1 ELSE 0 END) as resolvedTickets',
                'SUM(CASE WHEN t.status = :inProgress THEN 1 ELSE 0 END) as inProgressTickets',
                'SUM(CASE WHEN t.status = :open THEN 1 ELSE 0 END) as openTickets'
            )
            ->leftJoin('u.assignedTickets', 't')
            ->where('u.roles LIKE :role')
            ->andWhere('u.isActive = :active')
            ->setParameter('role', '%"ROLE_TECHNICIAN"%')
            ->setParameter('active', true)
            ->setParameter('resolved', 'Résolu')
            ->setParameter('inProgress', 'En cours')
            ->setParameter('open', 'Ouvert')
            ->groupBy('u.id')
            ->orderBy('resolvedTickets', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les techniciens disponibles (avec moins de X tickets en cours)
     *
     * @param int $maxTickets Nombre maximum de tickets en cours
     * @return User[]
     */
    public function findAvailableTechnicians(int $maxTickets = 10): array
    {
        return $this->createQueryBuilder('u')
            ->select('u', 'COUNT(t.id) as HIDDEN ticketCount')
            ->leftJoin('u.assignedTickets', 't', 'WITH', 't.status IN (:activeStatuses)')
            ->where('u.roles LIKE :role')
            ->andWhere('u.isActive = :active')
            ->setParameter('role', '%"ROLE_TECHNICIAN"%')
            ->setParameter('active', true)
            ->setParameter('activeStatuses', ['Ouvert', 'En cours'])
            ->groupBy('u.id')
            ->having('ticketCount < :maxTickets')
            ->setParameter('maxTickets', $maxTickets)
            ->orderBy('ticketCount', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve un utilisateur par email (case insensitive)
     *
     * @param string $email
     * @return User|null
     */
    public function findOneByEmailCaseInsensitive(string $email): ?User
    {
        return $this->createQueryBuilder('u')
            ->where('LOWER(u.email) = LOWER(:email)')
            ->setParameter('email', $email)
            ->getQuery()
            ->getOneOrNullResult();
    }
}