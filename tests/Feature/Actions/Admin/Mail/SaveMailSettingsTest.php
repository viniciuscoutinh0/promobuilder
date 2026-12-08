<?php

declare(strict_types=1);

use App\Actions\Admin\Mail\SaveMailSettings;
use App\Models\MailSettings;
use App\Models\User;

it('saves the extra domains lowercase and once each, and the limits', function (): void {
    config()->set('promobuilder.invite_domains', ['promofarma.com.br']);
    $admin = User::factory()->admin()->create();

    app(SaveMailSettings::class)->handle(['Fornecedor.com.br', 'fornecedor.com.br', 'parceiro.com'], 200, 5, $admin);

    expect(MailSettings::current())
        ->extra_domains->toBe(['fornecedor.com.br', 'parceiro.com'])
        ->daily_limit->toBe(200)
        ->per_minute_limit->toBe(5)
        ->updated_by->toBe($admin->id)
        ->allowedDomains()->toBe(['promofarma.com.br', 'fornecedor.com.br', 'parceiro.com']);
});
