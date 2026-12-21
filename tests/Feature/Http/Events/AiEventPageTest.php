<?php

declare(strict_types=1);

use App\Models\User;

it('shows the AI event page to guests, with every speaker and the three hackathon prizes', function (): void {
    $this->get(route('events.ai'))
        ->assertOk()
        ->assertSee(['Lucas Menezes', 'Jader Vogel', 'Vinicius Coutinho', 'Thiago Tristão'])
        ->assertSeeInOrder(['10.000', '7.500', '4.500'])
        ->assertSee('Studio IA')
        ->assertSee('http://studio.ia.promofarma.int', false);
});

it('shows the AI event page to signed-in people too', function (): void {
    $this->actingAs(User::factory()->create())->get(route('events.ai'))->assertOk();
});
