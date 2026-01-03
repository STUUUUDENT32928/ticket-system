<?php

namespace App\Service;

use App\Entity\Ticket;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Service de gestion des interactions avec l'API LLM (OpenAI, Azure OpenAI, etc.)
 * Gère l'analyse automatique des tickets, la génération de résumés et suggestions
 */
class LLMService
{
    private const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';
    private const MODEL = 'gpt-4';
    private const MAX_TOKENS = 500;
    private const TEMPERATURE = 0.7;

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private string $apiKey,
        private bool $aiEnabled = true
    ) {
    }

    /**
     * Analyse complète d'un ticket avec l'IA
     * Génère : résumé, mots-clés, priorité suggérée, solution suggérée
     */
    public function analyzeTicket(Ticket $ticket): array
    {
        if (!$this->aiEnabled) {
            $this->logger->info('AI is disabled, skipping ticket analysis');
            return $this->getEmptyAnalysis();
        }

        try {
            $analysis = [
                'summary' => $this->generateSummary($ticket),
                'keywords' => $this->extractKeywords($ticket),
                'suggestedPriority' => $this->suggestPriority($ticket),
                'suggestedSolution' => $this->suggestSolution($ticket),
            ];

            $this->logger->info('Ticket analyzed successfully', [
                'ticket_id' => $ticket->getId(),
                'summary_length' => strlen($analysis['summary'] ?? ''),
                'keywords_count' => count($analysis['keywords'] ?? []),
            ]);

            return $analysis;

        } catch (\Exception $e) {
            $this->logger->error('Failed to analyze ticket with AI', [
                'ticket_id' => $ticket->getId(),
                'error' => $e->getMessage(),
            ]);

            return $this->getEmptyAnalysis();
        }
    }

    /**
     * Génère un résumé concis du ticket
     */
    public function generateSummary(Ticket $ticket): ?string
    {
        $prompt = sprintf(
            "Résume ce ticket de support en 2-3 phrases maximum.\n\nTitre: %s\n\nDescription: %s",
            $ticket->getTitle(),
            $ticket->getDescription()
        );

        return $this->callLLM($prompt);
    }

    /**
     * Extrait les mots-clés principaux du ticket
     */
    public function extractKeywords(Ticket $ticket): array
    {
        $prompt = sprintf(
            "Extrait 5 mots-clés principaux de ce ticket de support. Réponds uniquement avec les mots-clés séparés par des virgules.\n\nTitre: %s\n\nDescription: %s",
            $ticket->getTitle(),
            $ticket->getDescription()
        );

        $response = $this->callLLM($prompt);

        if (!$response) {
            return [];
        }

        // Parse la réponse pour extraire les mots-clés
        $keywords = array_map('trim', explode(',', $response));
        return array_filter($keywords);
    }

    /**
     * Suggère une priorité basée sur l'analyse du contenu
     */
    public function suggestPriority(Ticket $ticket): ?string
    {
        $prompt = sprintf(
            "Analyse ce ticket de support et suggère une priorité parmi: Basse, Moyenne, Haute, Critique.\n\n" .
            "Critères:\n" .
            "- Basse: demande non urgente, amélioration\n" .
            "- Moyenne: problème standard, peut attendre\n" .
            "- Haute: impact sur l'activité, à traiter rapidement\n" .
            "- Critique: système bloqué, intervention immédiate\n\n" .
            "Titre: %s\n\nDescription: %s\n\n" .
            "Réponds uniquement par le mot de priorité (Basse, Moyenne, Haute ou Critique).",
            $ticket->getTitle(),
            $ticket->getDescription()
        );

        $response = $this->callLLM($prompt);

        // Normalise la réponse
        if ($response) {
            $normalized = trim(strtolower($response));
            return match(true) {
                str_contains($normalized, 'critique') => Ticket::PRIORITY_CRITICAL,
                str_contains($normalized, 'haute') => Ticket::PRIORITY_HIGH,
                str_contains($normalized, 'moyenne') => Ticket::PRIORITY_MEDIUM,
                str_contains($normalized, 'basse') => Ticket::PRIORITY_LOW,
                default => null,
            };
        }

        return null;
    }

    /**
     * Suggère une solution basée sur l'historique et le contenu
     */
    public function suggestSolution(Ticket $ticket): ?string
    {
        $prompt = sprintf(
            "En tant qu'assistant technique, propose une solution ou des pistes de résolution pour ce ticket.\n\n" .
            "Titre: %s\n\nDescription: %s\n\n" .
            "Fournis une réponse concise et professionnelle (3-4 phrases maximum).",
            $ticket->getTitle(),
            $ticket->getDescription()
        );

        return $this->callLLM($prompt);
    }

    /**
     * Résume une longue conversation de commentaires
     */
    public function summarizeComments(array $comments): ?string
    {
        if (empty($comments)) {
            return null;
        }

        $conversationText = '';
        foreach ($comments as $comment) {
            $author = $comment->getAuthor()->getFullName();
            $content = $comment->getContent();
            $date = $comment->getCreatedAt()->format('Y-m-d H:i');
            
            $conversationText .= sprintf("[%s - %s]: %s\n\n", $date, $author, $content);
        }

        $prompt = sprintf(
            "Résume cette conversation de support en quelques phrases clés:\n\n%s",
            $conversationText
        );

        return $this->callLLM($prompt);
    }

    /**
     * Classifie automatiquement un ticket dans une catégorie
     */
    public function suggestCategory(Ticket $ticket, array $availableCategories): ?string
    {
        $categoriesList = implode(', ', $availableCategories);

        $prompt = sprintf(
            "Parmi ces catégories: [%s], quelle est la plus appropriée pour ce ticket?\n\n" .
            "Titre: %s\n\nDescription: %s\n\n" .
            "Réponds uniquement par le nom de la catégorie.",
            $categoriesList,
            $ticket->getTitle(),
            $ticket->getDescription()
        );

        return $this->callLLM($prompt);
    }

    /**
     * Génère une réponse automatique basée sur le contexte
     */
    public function generateAutoResponse(Ticket $ticket): ?string
    {
        $prompt = sprintf(
            "En tant qu'assistant de support, génère une réponse professionnelle initiale pour ce ticket.\n\n" .
            "Titre: %s\n\nDescription: %s\n\n" .
            "La réponse doit:\n" .
            "- Accuser réception du ticket\n" .
            "- Montrer de l'empathie\n" .
            "- Indiquer les prochaines étapes si possible\n" .
            "- Rester concise (3-4 phrases)",
            $ticket->getTitle(),
            $ticket->getDescription()
        );

        return $this->callLLM($prompt);
    }

    /**
     * Appel générique à l'API LLM
     */
    private function callLLM(string $prompt, int $maxTokens = self::MAX_TOKENS): ?string
    {
        try {
            $response = $this->httpClient->request('POST', self::API_ENDPOINT, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => self::MODEL,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Tu es un assistant technique spécialisé dans l\'analyse et la résolution de tickets de support. Tu fournis des réponses claires, concises et professionnelles en français.'
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt
                        ]
                    ],
                    'max_tokens' => $maxTokens,
                    'temperature' => self::TEMPERATURE,
                ],
                'timeout' => 30,
            ]);

            $data = $response->toArray();

            if (isset($data['choices'][0]['message']['content'])) {
                return trim($data['choices'][0]['message']['content']);
            }

            $this->logger->warning('Unexpected API response format', ['data' => $data]);
            return null;

        } catch (\Exception $e) {
            $this->logger->error('LLM API call failed', [
                'error' => $e->getMessage(),
                'prompt_length' => strlen($prompt),
            ]);

            return null;
        }
    }

    /**
     * Vérifie si l'API IA est disponible et configurée
     */
    public function isAvailable(): bool
    {
        return $this->aiEnabled && !empty($this->apiKey);
    }

    /**
     * Retourne une analyse vide en cas d'erreur ou si l'IA est désactivée
     */
    private function getEmptyAnalysis(): array
    {
        return [
            'summary' => null,
            'keywords' => [],
            'suggestedPriority' => null,
            'suggestedSolution' => null,
        ];
    }

    /**
     * Teste la connexion à l'API
     */
    public function testConnection(): bool
    {
        try {
            $response = $this->callLLM('Réponds simplement "OK" si tu me reçois.', 10);
            return $response !== null;
        } catch (\Exception $e) {
            $this->logger->error('LLM connection test failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Analyse en batch plusieurs tickets
     */
    public function analyzeBatch(array $tickets): array
    {
        $results = [];

        foreach ($tickets as $ticket) {
            $results[$ticket->getId()] = $this->analyzeTicket($ticket);
        }

        return $results;
    }
}