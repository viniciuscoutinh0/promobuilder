<?php

declare(strict_types=1);

// The agent learns the deck's limits from the skill; the template enforces them from contract.json.
it('tells the agent the same limits the deck template enforces', function (): void {
    $limits = json_decode((string) file_get_contents(resource_path('deck-template/src/deck/contract.json')), true, flags: JSON_THROW_ON_ERROR)['limits'];
    $skill = (string) file_get_contents(resource_path('agent-skills/deck-layouts/SKILL.md'));

    expect($skill)
        ->toContain("more than {$limits['slides']} slides")
        ->toContain("1 to {$limits['kpis']} of")
        ->toContain("Up to {$limits['tableRows']} rows")
        ->toContain("at most {$limits['chartColors']} slices")
        ->toContain("2 to {$limits['cards']} cards")
        ->toContain("2 to {$limits['steps']} steps")
        ->toContain("1 to {$limits['stats']} smaller numbers")
        ->toContain("1 to {$limits['tagGroups']} groups")
        ->toContain("up to {$limits['tags']} tags");
});

it('tells the agent every background the deck template draws', function (): void {
    $tones = json_decode((string) file_get_contents(resource_path('deck-template/src/deck/contract.json')), true, flags: JSON_THROW_ON_ERROR)['tones'];
    $skill = (string) file_get_contents(resource_path('agent-skills/deck-layouts/SKILL.md'));

    foreach ($tones as $tone) {
        expect($skill)->toContain("`{$tone}`");
    }
});
