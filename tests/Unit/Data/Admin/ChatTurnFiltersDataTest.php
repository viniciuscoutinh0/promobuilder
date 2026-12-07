<?php

declare(strict_types=1);

use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\TurnKind;
use App\Enums\TurnSort;

it('reads the URL filters, ignoring blank and unknown values', function (): void {
    expect(ChatTurnFiltersData::fromFilters(['days' => '7', 'user' => '3', 'project' => '', 'model' => 'gpt-a', 'skill' => 'x', 'kind' => 'fix', 'problems' => true, 'sort' => 'cost']))
        ->toEqual(new ChatTurnFiltersData(days: 7, userId: 3, model: 'gpt-a', kind: TurnKind::Fix, onlyProblems: true, sort: TurnSort::Cost))
        ->and(ChatTurnFiltersData::fromFilters(['days' => '', 'kind' => 'nope', 'sort' => 'nope']))
        ->toEqual(new ChatTurnFiltersData(days: null));
});
