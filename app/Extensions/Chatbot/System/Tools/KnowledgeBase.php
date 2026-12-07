<?php

namespace App\Extensions\Chatbot\System\Tools;

use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\Chatbot\System\Embedders\Contracts\EmbedderInterface;
use App\Extensions\Chatbot\System\Embedders\OpenAIEmbedder;
use App\Extensions\Chatbot\System\Models\Chatbot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use JsonException;

class KnowledgeBase
{
    public Chatbot $chatbot;

    /**
     * @throws JsonException
     */
    public function call(
        EntityEnum $entityEnum,
        string $query,
        Collection $knowledgeBase,
    ): string {

        try {
            $generator = $this
                ->generator($entityEnum)
                ->setInput($query)
                ->generate();

            $queryEmbedding = $generator->embeddings[0]->embedding;
        } catch (\Throwable $e) {
            // Embedding provider unavailable (no balance, no credit, outage):
            // fall back to keyword matching so the knowledge base keeps working.
            Log::warning('Chatbot knowledge base: query embedding failed, using keyword search. ' . substr($e->getMessage(), 0, 200));

            return json_encode($this->keywordSearch($query, $knowledgeBase), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $results = [];

        foreach ($knowledgeBase as $embedding) {

            if (! $embedding['embedding']) {
                continue;
            }

            foreach ($embedding['embedding'] as $em) {
                $similarity = $this->cosineSimilarity(
                    $em['embedding'],
                    $queryEmbedding
                );

                $results[] = [
                    'content'    => $em['content'],
                    'similarity' => $similarity,
                ];
            }
        }

        usort($results, function ($a, $b) {
            return $b['similarity'] <=> $a['similarity'];
        });

        $results = array_slice($results, 0, 5);
        $texts = array_map(function ($r) {
            return $r['content'];
        }, $results);

        return json_encode($texts, JSON_THROW_ON_ERROR);
    }

    public function generator(EntityEnum $entityEnum): EmbedderInterface
    {
        return app(OpenAIEmbedder::class)->setEntity($entityEnum)->setUser($this->chatbot->user);
    }

    /**
     * Rank knowledge base chunks by how many query words they contain.
     * Used only when the query embedding cannot be generated.
     *
     * @return array<int, string>
     */
    private function keywordSearch(string $query, Collection $knowledgeBase): array
    {
        $stopWords = ['the', 'and', 'for', 'are', 'you', 'your', 'our', 'with', 'what', 'who', 'how', 'does', 'that', 'this', 'from', 'about', 'can', 'have', 'has', 'was', 'were', 'any', 'offered', 'offer'];

        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_unique(array_filter(
            $words,
            static fn ($word) => mb_strlen($word) >= 3 && ! in_array($word, $stopWords, true)
        )));

        if ($words === []) {
            return [];
        }

        $results = [];

        foreach ($knowledgeBase as $embedding) {
            if (! $embedding['embedding']) {
                continue;
            }

            foreach ($embedding['embedding'] as $em) {
                $content = (string) ($em['content'] ?? '');
                $haystack = mb_strtolower($content);
                $matched = 0;
                $hits = 0;

                foreach ($words as $word) {
                    $count = mb_substr_count($haystack, $word);

                    if ($count > 0) {
                        $matched++;
                        $hits += min($count, 5);
                    }
                }

                if ($matched > 0) {
                    $results[] = [
                        'content' => $content,
                        'score'   => $matched * 10 + $hits,
                    ];
                }
            }
        }

        usort($results, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_column(array_slice($results, 0, 5), 'content');
    }

    private function cosineSimilarity($vec1, $vec2)
    {
        $dot_product = 0.0;
        $vec1_magnitude = 0.0;
        $vec2_magnitude = 0.0;

        $length = count($vec1);

        for ($i = 0; $i < $length; $i++) {
            $dot_product += $vec1[$i] * $vec2[$i];
            $vec1_magnitude += $vec1[$i] * $vec1[$i];
            $vec2_magnitude += $vec2[$i] * $vec2[$i];
        }

        $vec1_magnitude = sqrt($vec1_magnitude);
        $vec2_magnitude = sqrt($vec2_magnitude);

        if ($vec1_magnitude == 0.0 || $vec2_magnitude == 0.0) {
            return 0.0;
        }

        return $dot_product / ($vec1_magnitude * $vec2_magnitude);
    }

    public function getChatbot(): Chatbot
    {
        return $this->chatbot;
    }

    public function setChatbot(Chatbot $chatbot): self
    {
        $this->chatbot = $chatbot;

        return $this;
    }
}
