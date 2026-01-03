<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\User;
use App\Entity\Notification;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fixtures complètes pour le système de tickets
 * Génère des utilisateurs, catégories, tickets et commentaires de test
 */
class AppFixtures extends Fixture
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        echo "\n🚀 Chargement des fixtures...\n\n";

        // ============================================
        // 1. CRÉATION DES UTILISATEURS
        // ============================================
        echo "👤 Création des utilisateurs...\n";
        
        $users = $this->createUsers($manager);
        
        // ============================================
        // 2. CRÉATION DES CATÉGORIES
        // ============================================
        echo "📁 Création des catégories...\n";
        
        $categories = $this->createCategories($manager);
        
        // ============================================
        // 3. CRÉATION DES TICKETS
        // ============================================
        echo "🎫 Création des tickets...\n";
        
        $tickets = $this->createTickets($manager, $users, $categories);
        
        // ============================================
        // 4. CRÉATION DES COMMENTAIRES
        // ============================================
        echo "💬 Création des commentaires...\n";
        
        $this->createComments($manager, $tickets, $users);
        
        // ============================================
        // 5. CRÉATION DES NOTIFICATIONS
        // ============================================
        echo "🔔 Création des notifications...\n";
        
        $this->createNotifications($manager, $users, $tickets);
        
        // ============================================
        // FLUSH FINAL
        // ============================================
        $manager->flush();

        echo "\n✅ Fixtures chargées avec succès !\n\n";
        $this->displayCredentials();
    }

    /**
     * Créer les utilisateurs de test
     */
    private function createUsers(ObjectManager $manager): array
    {
        $users = [];

        // Administrateur
        $admin = new User();
        $admin->setEmail('admin@ticketsystem.local');
        $admin->setFirstName('Admin');
        $admin->setLastName('System');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'admin123'));
        $admin->setIsActive(true);
        $manager->persist($admin);
        $users['admin'] = $admin;

        // Techniciens
        $technicians = [
            ['Jean', 'Dupont', 'jean.dupont@ticketsystem.local'],
            ['Marie', 'Martin', 'marie.martin@ticketsystem.local'],
            ['Pierre', 'Durand', 'pierre.durand@ticketsystem.local'],
            ['Sophie', 'Bernard', 'sophie.bernard@ticketsystem.local'],
        ];

        foreach ($technicians as $index => $data) {
            $tech = new User();
            $tech->setEmail($data[2]);
            $tech->setFirstName($data[0]);
            $tech->setLastName($data[1]);
            $tech->setRoles(['ROLE_TECHNICIAN']);
            $tech->setPassword($this->passwordHasher->hashPassword($tech, 'tech123'));
            $tech->setIsActive(true);
            $manager->persist($tech);
            $users['tech' . ($index + 1)] = $tech;
        }

        // Utilisateurs normaux
        $regularUsers = [
            ['Alice', 'Rousseau', 'alice.rousseau@ticketsystem.local'],
            ['Bob', 'Leroy', 'bob.leroy@ticketsystem.local'],
            ['Charlotte', 'Moreau', 'charlotte.moreau@ticketsystem.local'],
            ['David', 'Simon', 'david.simon@ticketsystem.local'],
            ['Emma', 'Laurent', 'emma.laurent@ticketsystem.local'],
            ['Francois', 'Lefebvre', 'francois.lefebvre@ticketsystem.local'],
        ];

        foreach ($regularUsers as $index => $data) {
            $user = new User();
            $user->setEmail($data[2]);
            $user->setFirstName($data[0]);
            $user->setLastName($data[1]);
            $user->setRoles(['ROLE_USER']);
            $user->setPassword($this->passwordHasher->hashPassword($user, 'user123'));
            $user->setIsActive(true);
            $manager->persist($user);
            $users['user' . ($index + 1)] = $user;
        }

        return $users;
    }

    /**
     * Créer les catégories
     */
    private function createCategories(ObjectManager $manager): array
    {
        $categoriesData = [
            ['Informatique', 'Problèmes liés au matériel et logiciels informatiques', '#007bff'],
            ['Réseau', 'Problèmes de connexion, VPN, WiFi', '#28a745'],
            ['Sécurité', 'Incidents de sécurité, virus, accès non autorisés', '#dc3545'],
            ['Accès', 'Demandes d\'accès, permissions, comptes utilisateurs', '#ffc107'],
            ['Matériel', 'Problèmes de matériel, imprimantes, périphériques', '#17a2b8'],
            ['Téléphonie', 'Problèmes de téléphone, visioconférence', '#6610f2'],
            ['Application', 'Bugs d\'applications métier', '#fd7e14'],
            ['Autre', 'Autres demandes et questions', '#6c757d'],
        ];

        $categories = [];
        foreach ($categoriesData as $data) {
            $category = new Category();
            $category->setName($data[0]);
            $category->setDescription($data[1]);
            $category->setColor($data[2]);
            $manager->persist($category);
            $categories[] = $category;
        }

        return $categories;
    }

    /**
     * Créer les tickets de test
     */
    private function createTickets(ObjectManager $manager, array $users, array $categories): array
    {
        $ticketsData = [
            // Tickets critiques
            [
                'title' => 'Serveur principal inaccessible',
                'description' => 'Le serveur principal ne répond plus depuis 10h ce matin. Tous les services sont affectés. Les utilisateurs ne peuvent plus accéder aux applications métier.',
                'priority' => Ticket::PRIORITY_CRITICAL,
                'status' => Ticket::STATUS_IN_PROGRESS,
                'category_index' => 0, // Informatique
                'creator' => 'user1',
                'assigned' => 'tech1',
                'ai_analyzed' => true,
            ],
            [
                'title' => 'Panne électrique salle serveur',
                'description' => 'Coupure électrique dans la salle serveur. Les UPS sont en train de se décharger. Intervention urgente nécessaire.',
                'priority' => Ticket::PRIORITY_CRITICAL,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 0,
                'creator' => 'admin',
                'assigned' => 'tech2',
                'ai_analyzed' => true,
            ],
            // Tickets haute priorité
            [
                'title' => 'Base de données de production lente',
                'description' => 'La base de données de production répond très lentement depuis ce matin. Les requêtes prennent plus de 30 secondes.',
                'priority' => Ticket::PRIORITY_HIGH,
                'status' => Ticket::STATUS_IN_PROGRESS,
                'category_index' => 0,
                'creator' => 'user2',
                'assigned' => 'tech1',
                'ai_analyzed' => true,
            ],
            [
                'title' => 'Impossible de se connecter au VPN',
                'description' => 'Je ne peux plus me connecter au VPN depuis ce matin. Message d\'erreur : "Authentification échouée".',
                'priority' => Ticket::PRIORITY_HIGH,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 1, // Réseau
                'creator' => 'user3',
                'assigned' => 'tech3',
                'ai_analyzed' => true,
            ],
            [
                'title' => 'Email de phishing reçu',
                'description' => 'J\'ai reçu un email suspect prétendant venir de la DSI demandant mes identifiants. Je l\'ai marqué comme spam mais je préfère signaler.',
                'priority' => Ticket::PRIORITY_HIGH,
                'status' => Ticket::STATUS_RESOLVED,
                'category_index' => 2, // Sécurité
                'creator' => 'user4',
                'assigned' => 'tech2',
                'ai_analyzed' => true,
                'resolved_days_ago' => 1,
            ],
            // Tickets priorité moyenne
            [
                'title' => 'Demande d\'installation de logiciel',
                'description' => 'J\'aurais besoin d\'installer Adobe Photoshop CC sur mon poste de travail pour un nouveau projet.',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 0,
                'creator' => 'user5',
                'assigned' => null,
                'ai_analyzed' => true,
            ],
            [
                'title' => 'Création de compte utilisateur',
                'description' => 'Bonjour, nous avons un nouveau collaborateur qui arrive lundi. Pourriez-vous créer son compte utilisateur ? Nom : Martin Dubois, Service : Marketing',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 3, // Accès
                'creator' => 'user6',
                'assigned' => 'tech4',
                'ai_analyzed' => true,
            ],
            [
                'title' => 'Imprimante ne fonctionne plus',
                'description' => 'L\'imprimante du 3ème étage (HP LaserJet) ne fonctionne plus. Tous les voyants sont éteints.',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'status' => Ticket::STATUS_IN_PROGRESS,
                'category_index' => 4, // Matériel
                'creator' => 'user1',
                'assigned' => 'tech3',
                'ai_analyzed' => false,
            ],
            // Tickets basse priorité
            [
                'title' => 'Demande de nouvelle souris',
                'description' => 'Ma souris commence à avoir des problèmes (double-clic intempestif). Pourrais-je en avoir une nouvelle ?',
                'priority' => Ticket::PRIORITY_LOW,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 4,
                'creator' => 'user2',
                'assigned' => null,
                'ai_analyzed' => false,
            ],
            [
                'title' => 'Question sur l\'utilisation d\'Outlook',
                'description' => 'Comment puis-je créer une règle pour filtrer automatiquement mes emails ?',
                'priority' => Ticket::PRIORITY_LOW,
                'status' => Ticket::STATUS_RESOLVED,
                'category_index' => 7, // Autre
                'creator' => 'user3',
                'assigned' => 'tech1',
                'ai_analyzed' => false,
                'resolved_days_ago' => 2,
            ],
            // Tickets fermés
            [
                'title' => 'Problème d\'impression réglé',
                'description' => 'Mon imprimante n\'imprimait plus en couleur. Le problème est maintenant résolu.',
                'priority' => Ticket::PRIORITY_LOW,
                'status' => Ticket::STATUS_CLOSED,
                'category_index' => 4,
                'creator' => 'user4',
                'assigned' => 'tech2',
                'ai_analyzed' => false,
                'resolved_days_ago' => 5,
            ],
            // Tickets supplémentaires
            [
                'title' => 'Mise à jour Windows bloquée',
                'description' => 'La mise à jour Windows reste bloquée à 35% depuis 2 heures.',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 0,
                'creator' => 'user5',
                'assigned' => null,
                'ai_analyzed' => true,
            ],
            [
                'title' => 'WiFi instable',
                'description' => 'La connexion WiFi est très instable dans l\'open space. Déconnexions fréquentes.',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'status' => Ticket::STATUS_OPEN,
                'category_index' => 1,
                'creator' => 'user6',
                'assigned' => 'tech3',
                'ai_analyzed' => true,
            ],
        ];

        $tickets = [];
        foreach ($ticketsData as $data) {
            $ticket = new Ticket();
            $ticket->setTitle($data['title']);
            $ticket->setDescription($data['description']);
            $ticket->setPriority($data['priority']);
            $ticket->setStatus($data['status']);
            $ticket->setCategory($categories[$data['category_index']]);
            $ticket->setCreator($users[$data['creator']]);
            
            if ($data['assigned']) {
                $ticket->setAssignedTo($users[$data['assigned']]);
            }

            // Simuler des dates de création variées
            $daysAgo = rand(0, 30);
            $createdAt = new \DateTime("-{$daysAgo} days");
            $ticket->setCreatedAt($createdAt);
            $ticket->setUpdatedAt(clone $createdAt);

            // Si résolu
            if (isset($data['resolved_days_ago']) && $data['resolved_days_ago']) {
                $resolvedAt = new \DateTime("-{$data['resolved_days_ago']} days");
                $ticket->setResolvedAt($resolvedAt);
                
                if ($data['status'] === Ticket::STATUS_CLOSED) {
                    $ticket->setClosedAt($resolvedAt);
                }
            }

            // Données IA simulées
            if ($data['ai_analyzed']) {
                $ticket->setAiAnalyzed(true);
                $ticket->setAiSummary($this->generateAiSummary($ticket));
                $ticket->setAiKeywords($this->generateAiKeywords($ticket));
                $ticket->setAiSuggestedPriority($ticket->getPriority());
                $ticket->setAiSuggestedSolution($this->generateAiSolution($ticket));
                $ticket->setAiAnalyzedAt(clone $createdAt);
            }

            $manager->persist($ticket);
            $tickets[] = $ticket;
        }

        return $tickets;
    }

    /**
     * Créer les commentaires
     */
    private function createComments(ObjectManager $manager, array $tickets, array $users): void
    {
        // Commentaires sur le premier ticket (serveur inaccessible)
        $comment1 = new Comment();
        $comment1->setTicket($tickets[0]);
        $comment1->setAuthor($users['tech1']);
        $comment1->setContent('Je regarde ça immédiatement. Le serveur semble effectivement injoignable.');
        $comment1->setCreatedAt(new \DateTime('-1 hour'));
        $manager->persist($comment1);

        $comment2 = new Comment();
        $comment2->setTicket($tickets[0]);
        $comment2->setAuthor($users['admin']);
        $comment2->setContent('Merci de nous tenir informés. C\'est bloquant pour toute l\'équipe.');
        $comment2->setCreatedAt(new \DateTime('-50 minutes'));
        $manager->persist($comment2);

        // Commentaire interne
        $comment3 = new Comment();
        $comment3->setTicket($tickets[0]);
        $comment3->setAuthor($users['tech2']);
        $comment3->setContent('Le problème vient du switch principal. Je vais faire un reboot.');
        $comment3->setIsInternal(true);
        $comment3->setCreatedAt(new \DateTime('-40 minutes'));
        $manager->persist($comment3);

        // Commentaires sur le ticket de phishing (résolu)
        $comment4 = new Comment();
        $comment4->setTicket($tickets[4]);
        $comment4->setAuthor($users['tech2']);
        $comment4->setContent('Merci pour le signalement. C\'est effectivement une tentative de phishing. J\'ai bloqué l\'expéditeur.');
        $comment4->setCreatedAt(new \DateTime('-1 day'));
        $manager->persist($comment4);

        $comment5 = new Comment();
        $comment5->setTicket($tickets[4]);
        $comment5->setAuthor($users['user4']);
        $comment5->setContent('Parfait, merci pour la rapidité !');
        $comment5->setCreatedAt(new \DateTime('-1 day'));
        $manager->persist($comment5);

        // Commentaires supplémentaires
        $comment6 = new Comment();
        $comment6->setTicket($tickets[2]);
        $comment6->setAuthor($users['tech1']);
        $comment6->setContent('J\'ai identifié plusieurs requêtes problématiques. Je travaille sur l\'optimisation.');
        $comment6->setCreatedAt(new \DateTime('-2 hours'));
        $manager->persist($comment6);
    }

    /**
     * Créer les notifications
     */
    private function createNotifications(ObjectManager $manager, array $users, array $tickets): void
    {
        // Notification pour le technicien 1
        $notif1 = new Notification();
        $notif1->setUser($users['tech1']);
        $notif1->setTitle('Nouveau ticket assigné');
        $notif1->setMessage(sprintf('Le ticket #%d vous a été assigné', $tickets[0]->getId() ?? 1));
        $notif1->setType('assignment');
        $notif1->setRelatedTicket($tickets[0]);
        $notif1->setIsRead(false);
        $notif1->setCreatedAt(new \DateTime('-1 hour'));
        $manager->persist($notif1);

        // Notification pour un utilisateur
        $notif2 = new Notification();
        $notif2->setUser($users['user1']);
        $notif2->setTitle('Changement de statut');
        $notif2->setMessage('Votre ticket est maintenant en cours de traitement');
        $notif2->setType('status_change');
        $notif2->setRelatedTicket($tickets[0]);
        $notif2->setIsRead(false);
        $notif2->setCreatedAt(new \DateTime('-50 minutes'));
        $manager->persist($notif2);

        // Notification lue
        $notif3 = new Notification();
        $notif3->setUser($users['user4']);
        $notif3->setTitle('Ticket résolu');
        $notif3->setMessage('Votre ticket concernant le phishing a été résolu');
        $notif3->setType('ticket_resolved');
        $notif3->setRelatedTicket($tickets[4]);
        $notif3->setIsRead(true);
        $notif3->setReadAt(new \DateTime('-1 day'));
        $notif3->setCreatedAt(new \DateTime('-1 day'));
        $manager->persist($notif3);
    }

    /**
     * Générer un résumé IA simulé
     */
    private function generateAiSummary(Ticket $ticket): string
    {
        $summaries = [
            "L'utilisateur signale un problème nécessitant une intervention technique urgente.",
            "Demande d'assistance technique pour résoudre un incident bloquant.",
            "Problème technique identifié nécessitant l'intervention d'un technicien qualifié.",
        ];
        
        return $summaries[array_rand($summaries)];
    }

    /**
     * Générer des mots-clés IA simulés
     */
    private function generateAiKeywords(Ticket $ticket): array
    {
        $allKeywords = ['serveur', 'connexion', 'réseau', 'sécurité', 'matériel', 'logiciel', 'urgent', 'bloquant'];
        shuffle($allKeywords);
        return array_slice($allKeywords, 0, rand(3, 5));
    }

    /**
     * Générer une solution IA simulée
     */
    private function generateAiSolution(Ticket $ticket): string
    {
        return "Vérifier la configuration système et procéder aux étapes de dépannage standard. "
             . "Si le problème persiste, contacter le support de niveau 2.";
    }

    /**
     * Afficher les identifiants de connexion
     */
    private function displayCredentials(): void
    {
        echo "═══════════════════════════════════════════════════════════\n";
        echo "                 COMPTES DE TEST CRÉÉS                     \n";
        echo "═══════════════════════════════════════════════════════════\n\n";
        
        echo "👨‍💼 ADMINISTRATEUR\n";
        echo "   Email    : admin@ticketsystem.local\n";
        echo "   Password : admin123\n\n";
        
        echo "👨‍🔧 TECHNICIENS\n";
        echo "   Email    : jean.dupont@ticketsystem.local\n";
        echo "   Password : tech123\n\n";
        
        echo "👤 UTILISATEURS\n";
        echo "   Email    : alice.rousseau@ticketsystem.local\n";
        echo "   Password : user123\n\n";
        
        echo "═══════════════════════════════════════════════════════════\n";
        echo "📊 STATISTIQUES\n";
        echo "   - 11 utilisateurs créés\n";
        echo "   - 8 catégories créées\n";
        echo "   - 13 tickets créés\n";
        echo "   - 6 commentaires créés\n";
        echo "   - 3 notifications créées\n";
        echo "═══════════════════════════════════════════════════════════\n\n";
    }
}