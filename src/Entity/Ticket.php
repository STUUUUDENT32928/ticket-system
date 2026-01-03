<?php

namespace App\Entity;

use App\Repository\TicketRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Ticket
{
    // Constantes pour les statuts
    public const STATUS_OPEN = 'Ouvert';
    public const STATUS_IN_PROGRESS = 'En cours';
    public const STATUS_RESOLVED = 'Résolu';
    public const STATUS_CLOSED = 'Fermé';

    // Constantes pour les priorités
    public const PRIORITY_LOW = 'Basse';
    public const PRIORITY_MEDIUM = 'Moyenne';
    public const PRIORITY_HIGH = 'Haute';
    public const PRIORITY_CRITICAL = 'Critique';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre est obligatoire')]
    #[Assert\Length(
        min: 5,
        max: 255,
        minMessage: 'Le titre doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le titre ne peut pas dépasser {{ limit }} caractères'
    )]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La description est obligatoire')]
    #[Assert\Length(
        min: 10,
        minMessage: 'La description doit contenir au moins {{ limit }} caractères'
    )]
    private ?string $description = null;

    #[ORM\Column(length: 50)]
    private string $status = self::STATUS_OPEN;

    #[ORM\Column(length: 50)]
    private string $priority = self::PRIORITY_MEDIUM;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $resolvedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $closedAt = null;

    // Créateur du ticket
    #[ORM\ManyToOne(inversedBy: 'createdTickets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $creator = null;

    // Technicien assigné
    #[ORM\ManyToOne(inversedBy: 'assignedTickets')]
    private ?User $assignedTo = null;

    // Catégorie du ticket
    #[ORM\ManyToOne(inversedBy: 'tickets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Category $category = null;

    // Commentaires
    #[ORM\OneToMany(mappedBy: 'ticket', targetEntity: Comment::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $comments;

    // Pièces jointes
    #[ORM\OneToMany(mappedBy: 'ticket', targetEntity: Attachment::class, cascade: ['persist', 'remove'])]
    private Collection $attachments;

    // ============================================
    // CHAMPS IA (Analyse automatique)
    // ============================================

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $aiSummary = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $aiKeywords = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $aiSuggestedPriority = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $aiSuggestedSolution = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $aiAnalyzed = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $aiAnalyzedAt = null;

    public function __construct()
    {
        $this->comments = new ArrayCollection();
        $this->attachments = new ArrayCollection();
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        // Mise à jour automatique des dates selon le statut
        if ($status === self::STATUS_RESOLVED && !$this->resolvedAt) {
            $this->resolvedAt = new \DateTime();
        }

        if ($status === self::STATUS_CLOSED && !$this->closedAt) {
            $this->closedAt = new \DateTime();
        }

        return $this;
    }

    public function getPriority(): string
    {
        return $this->priority;
    }

    public function setPriority(string $priority): static
    {
        $this->priority = $priority;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getResolvedAt(): ?\DateTimeInterface
    {
        return $this->resolvedAt;
    }

    public function setResolvedAt(?\DateTimeInterface $resolvedAt): static
    {
        $this->resolvedAt = $resolvedAt;
        return $this;
    }

    public function getClosedAt(): ?\DateTimeInterface
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTimeInterface $closedAt): static
    {
        $this->closedAt = $closedAt;
        return $this;
    }

    public function getCreator(): ?User
    {
        return $this->creator;
    }

    public function setCreator(?User $creator): static
    {
        $this->creator = $creator;
        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): static
    {
        $this->assignedTo = $assignedTo;
        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;
        return $this;
    }

    /**
     * @return Collection<int, Comment>
     */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    public function addComment(Comment $comment): static
    {
        if (!$this->comments->contains($comment)) {
            $this->comments->add($comment);
            $comment->setTicket($this);
        }

        return $this;
    }

    public function removeComment(Comment $comment): static
    {
        if ($this->comments->removeElement($comment)) {
            if ($comment->getTicket() === $this) {
                $comment->setTicket(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Attachment>
     */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }

    public function addAttachment(Attachment $attachment): static
    {
        if (!$this->attachments->contains($attachment)) {
            $this->attachments->add($attachment);
            $attachment->setTicket($this);
        }

        return $this;
    }

    // ============================================
    // MÉTHODES IA
    // ============================================

    public function getAiSummary(): ?string
    {
        return $this->aiSummary;
    }

    public function setAiSummary(?string $aiSummary): static
    {
        $this->aiSummary = $aiSummary;
        return $this;
    }

    public function getAiKeywords(): ?array
    {
        return $this->aiKeywords;
    }

    public function setAiKeywords(?array $aiKeywords): static
    {
        $this->aiKeywords = $aiKeywords;
        return $this;
    }

    public function getAiSuggestedPriority(): ?string
    {
        return $this->aiSuggestedPriority;
    }

    public function setAiSuggestedPriority(?string $aiSuggestedPriority): static
    {
        $this->aiSuggestedPriority = $aiSuggestedPriority;
        return $this;
    }

    public function getAiSuggestedSolution(): ?string
    {
        return $this->aiSuggestedSolution;
    }

    public function setAiSuggestedSolution(?string $aiSuggestedSolution): static
    {
        $this->aiSuggestedSolution = $aiSuggestedSolution;
        return $this;
    }

    public function isAiAnalyzed(): bool
    {
        return $this->aiAnalyzed;
    }

    public function setAiAnalyzed(bool $aiAnalyzed): static
    {
        $this->aiAnalyzed = $aiAnalyzed;
        if ($aiAnalyzed && !$this->aiAnalyzedAt) {
            $this->aiAnalyzedAt = new \DateTime();
        }
        return $this;
    }

    public function getAiAnalyzedAt(): ?\DateTimeInterface
    {
        return $this->aiAnalyzedAt;
    }

    // ============================================
    // MÉTHODES UTILITAIRES
    // ============================================

    /**
     * Calcule le temps de résolution en heures
     */
    public function getResolutionTime(): ?int
    {
        if (!$this->resolvedAt) {
            return null;
        }

        $interval = $this->createdAt->diff($this->resolvedAt);
        return ($interval->days * 24) + $interval->h;
    }

    /**
     * Retourne une classe CSS selon la priorité
     */
    public function getPriorityBadgeClass(): string
    {
        return match($this->priority) {
            self::PRIORITY_CRITICAL => 'badge bg-danger',
            self::PRIORITY_HIGH => 'badge bg-warning',
            self::PRIORITY_MEDIUM => 'badge bg-info',
            self::PRIORITY_LOW => 'badge bg-secondary',
            default => 'badge bg-secondary',
        };
    }

    /**
     * Retourne une classe CSS selon le statut
     */
    public function getStatusBadgeClass(): string
    {
        return match($this->status) {
            self::STATUS_OPEN => 'badge bg-primary',
            self::STATUS_IN_PROGRESS => 'badge bg-warning',
            self::STATUS_RESOLVED => 'badge bg-success',
            self::STATUS_CLOSED => 'badge bg-secondary',
            default => 'badge bg-secondary',
        };
    }

    /**
     * Liste tous les statuts disponibles
     */
    public static function getAvailableStatuses(): array
    {
        return [
            self::STATUS_OPEN,
            self::STATUS_IN_PROGRESS,
            self::STATUS_RESOLVED,
            self::STATUS_CLOSED,
        ];
    }

    /**
     * Liste toutes les priorités disponibles
     */
    public static function getAvailablePriorities(): array
    {
        return [
            self::PRIORITY_LOW,
            self::PRIORITY_MEDIUM,
            self::PRIORITY_HIGH,
            self::PRIORITY_CRITICAL,
        ];
    }

    public function setAiAnalyzedAt(?\DateTime $aiAnalyzedAt): static
    {
        $this->aiAnalyzedAt = $aiAnalyzedAt;

        return $this;
    }

    public function removeAttachment(Attachment $attachment): static
    {
        if ($this->attachments->removeElement($attachment)) {
            // set the owning side to null (unless already changed)
            if ($attachment->getTicket() === $this) {
                $attachment->setTicket(null);
            }
        }

        return $this;
    }
}