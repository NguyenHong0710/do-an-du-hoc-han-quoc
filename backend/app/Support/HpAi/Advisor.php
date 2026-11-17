<?php
namespace App\Support\HpAi;
final class Advisor {
    public function __construct(private Catalog $catalog, private Criteria $criteria, private GeminiClient $gemini) {}
    public function plan(string $message, array $previous): array {
        $schools = $this->catalog->schools();
        $query = $this->criteria->extract($message, $previous, $schools);
        return $this->catalog->build($query, $schools, $query['reset'] ? [] : $previous);
    }
    public function answer(array $plan): array {
        $reply = $this->gemini->compose($plan);
        return [
            'text'=>implode("\n\n", array_filter([str_replace('{profile}', $plan['profile'], $reply['opening']), ...$plan['paragraphs']])),
            'cards'=>$plan['cards'], 'question'=>$plan['question'], 'note'=>$plan['note'],
            'compare_url'=>$plan['compare_url'], 'offer_handoff'=>$plan['offer_handoff'], 'provider'=>'gemini',
        ];
    }
    public function context(array $plan): array {
        return array_intersect_key($plan, array_flip(['criteria','pending','schools','offer_handoff']));
    }
}
