<?php

namespace App\Security;

use App\Entity\Ticket;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class TicketVoter extends Voter
{
    public const VIEW = 'view';
    public const EDIT = 'edit';

    protected function supports(string $attribute, $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::EDIT], true)) {
            return false;
        }

        if (!$subject instanceof Ticket) {
            return false;
        }

        return true;
    }

    /** @param Ticket $subject */
    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            // anonymous users
            return false;
        }

        // Admin can do anything
        if ($user->isAdmin()) {
            return true;
        }

        switch ($attribute) {
            case self::VIEW:
                return $this->canView($subject, $user);
            case self::EDIT:
                return $this->canEdit($subject, $user);
        }

        return false;
    }

    private function canView(Ticket $ticket, User $user): bool
    {
        // Creator can view
        if ($ticket->getCreator() && $ticket->getCreator()->getId() === $user->getId()) {
            return true;
        }

        // Assigned technician can view
        if ($ticket->getAssignedTo() && $ticket->getAssignedTo()->getId() === $user->getId()) {
            return true;
        }

        // Technicians may view tickets assigned to them only
        if ($user->isTechnician()) {
            return $ticket->getAssignedTo() && $ticket->getAssignedTo()->getId() === $user->getId();
        }

        return false;
    }

    private function canEdit(Ticket $ticket, User $user): bool
    {
        // Admin already handled

        // Creator can edit their own ticket
        if ($ticket->getCreator() && $ticket->getCreator()->getId() === $user->getId()) {
            return true;
        }

        // Assigned technician can edit
        if ($ticket->getAssignedTo() && $ticket->getAssignedTo()->getId() === $user->getId()) {
            return true;
        }

        return false;
    }
}
