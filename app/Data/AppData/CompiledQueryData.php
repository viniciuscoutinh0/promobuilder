<?php

declare(strict_types=1);

namespace App\Data\AppData;

/**
 * A db/queries file checked at build time: its single read statement and the parameters the app
 * must send (":current_user" left out: the gateway fills it).
 */
final readonly class CompiledQueryData
{
    /**
     * @param  list<string>  $params
     */
    public function __construct(
        public string $sql,
        public array $params,
    ) {}

    /**
     * @param  array{sql: string, params: list<string>}  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self($stored['sql'], array_values($stored['params']));
    }

    /**
     * @return array{sql: string, params: list<string>}
     */
    public function toArray(): array
    {
        return ['sql' => $this->sql, 'params' => $this->params];
    }
}
