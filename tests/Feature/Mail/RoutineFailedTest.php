<?php

declare(strict_types=1);

use App\Mail\RoutineFailed;
use App\Models\Project;
use App\Models\RoutineRun;

it('names the routine, the project and the reason, with a link to the routines', function (): void {
    $run = RoutineRun::factory()->for(Project::factory()->create(['name' => 'Compras *2026*']))->failed('Table "produtos" is not declared.')->create();

    $mail = new RoutineFailed($run);

    $mail->assertHasSubject('A rotina "estoque-baixo" de "Compras *2026*" falhou');
    $mail->assertSeeInHtml('is not declared.');
    $mail->assertSeeInText('Table "produtos" is not declared.');
    $mail->assertSeeInText('section=rotinas');
});
