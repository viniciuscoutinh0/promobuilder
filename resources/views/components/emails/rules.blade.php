@props(['settings'])

<flux:accordion {{ $attributes }}>
    <flux:accordion.item heading="Ver detalhes">
        <ul class="list-disc space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
            <li>Só para e-mails de {{ implode(', ', $settings->allowedDomains()) }}, até 10 destinatários por envio.</li>
            <li>Até {{ Illuminate\Support\Number::format($settings->daily_limit, locale: app()->getLocale()) }} e-mails por dia por projeto e {{ $settings->per_minute_limit }} por minuto por pessoa no app.</li>
            <li>O texto vem de modelos na pasta <code>emails/</code>, revisados a cada versão. O app só escolhe o modelo e preenche os campos.</li>
            <li>No preview, todo e-mail vai só para quem está testando, com [preview] no assunto.</li>
            <li>Anexos: até 3 arquivos e 5 MB no total (PDF, imagem, CSV, Excel ou Word).</li>
        </ul>
    </flux:accordion.item>
</flux:accordion>
