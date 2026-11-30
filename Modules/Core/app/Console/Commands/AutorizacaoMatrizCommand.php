<?php

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Support\AutorizacaoMatriz;

class AutorizacaoMatrizCommand extends Command
{
    protected $signature = 'core:autorizacao-matriz
        {--formato=tabela : tabela, md ou json}
        {--modulo= : Filtra por módulo (ex.: faturacao)}
        {--atualizar-baseline : Reescreve a baseline das rotas autenticadas sem permissão}';

    protected $description = 'Matriz de autorização: que verificação (permissão, papel ou nenhuma) cada rota autenticada declara';

    public function handle(AutorizacaoMatriz $matriz): int
    {
        if ($this->option('atualizar-baseline')) {
            $matriz->guardarBaseline();
            $this->info('Baseline atualizada: '.AutorizacaoMatriz::CAMINHO_BASELINE.' ('.count($matriz->semPermissao()).' rotas sem permissão).');

            return self::SUCCESS;
        }

        $formato = (string) $this->option('formato');

        if (! in_array($formato, ['tabela', 'md', 'json'], true)) {
            $this->error('Formato desconhecido: use tabela, md ou json.');

            return self::FAILURE;
        }

        $linhas = $matriz->linhas();
        $modulo = strtolower(trim((string) $this->option('modulo')));

        if ($modulo !== '') {
            $linhas = array_values(array_filter($linhas, fn (array $l): bool => $l['modulo'] === $modulo));
        }

        match ($formato) {
            'json' => $this->line((string) json_encode($linhas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'md' => $this->line($this->markdown($linhas)),
            default => $this->tabela($linhas),
        };

        return self::SUCCESS;
    }

    /** @param  list<array<string, mixed>>  $linhas */
    protected function tabela(array $linhas): void
    {
        $this->table(
            ['Módulo', 'Método', 'URI', 'Proteção', 'Detalhe'],
            array_map(fn (array $l): array => [$l['modulo'], $l['metodos'], $l['uri'], $l['protecao'], $l['detalhe']], $linhas),
        );

        $this->newLine();
        $this->table(
            ['Módulo', 'permissao', 'papel', 'papel-negativo', 'nenhuma', 'total'],
            array_map(
                fn (string $modulo, array $c): array => [$modulo, $c['permissao'], $c['papel'], $c['papel-negativo'], $c['nenhuma'], $c['total']],
                array_keys(AutorizacaoMatriz::resumo($linhas)),
                array_values(AutorizacaoMatriz::resumo($linhas)),
            ),
        );
    }

    /** @param  list<array<string, mixed>>  $linhas */
    protected function markdown(array $linhas): string
    {
        $s = ['## Resumo por módulo', '', '| Módulo | permissão | papel | papel negativo | nenhuma | total |', '|---|---:|---:|---:|---:|---:|'];

        foreach (AutorizacaoMatriz::resumo($linhas) as $modulo => $c) {
            $s[] = "| {$modulo} | {$c['permissao']} | {$c['papel']} | {$c['papel-negativo']} | {$c['nenhuma']} | {$c['total']} |";
        }

        $s = array_merge($s, ['', '## Rotas', '', '| Módulo | Método | URI | Nome | Proteção | Detalhe |', '|---|---|---|---|---|---|']);

        foreach ($linhas as $l) {
            $celulas = [
                $l['modulo'],
                str_replace('|', '/', $l['metodos']),
                '`'.$l['uri'].'`',
                $l['nome'] ? '`'.$l['nome'].'`' : '—',
                $l['protecao'],
                $l['detalhe'] !== '' ? '`'.str_replace('|', '\\|', $l['detalhe']).'`' : '—',
            ];
            $s[] = '| '.implode(' | ', $celulas).' |';
        }

        return implode("\n", $s);
    }
}
