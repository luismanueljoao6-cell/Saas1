<?php

namespace Modules\\Faturacao\\Console;

use Illuminate\\Console\\Command;
use Illuminate\\Support\\Carbon;
use Modules\\Core\\Models\\Empresa;
use Modules\\Faturacao\\Services\\AuditarSnapshotsFiscais;

class AuditarSnapshotsFiscaisCommand extends Command
{
    protected $signature = 'faturacao:saft-auditar-snapshots
        {empresa : ID da empresa}
        {inicio : Data inicial (AAAA-MM-DD)}
        {fim : Data final (AAAA-MM-DD)}';

    protected $description = 'Audita snapshots fiscais sem alterar documentos nem reconstruir dados históricos';

    public function handle(AuditarSnapshotsFiscais $auditoria): int
    {
        $inicio = $this->data((string) $this->argument('inicio'));
        $fim = $this->data((string) $this->argument('fim'));

        if (! $inicio || ! $fim || $fim->lt($inicio)) {
            $this->error('Período inválido. Usa datas AAAA-MM-DD e fim igual ou posterior ao início.');
            return self::FAILURE;
        }

        $empresa = Empresa::query()->find((int) $this->argument('empresa'));
        if (! $empresa) {
            $this->error('Empresa não encontrada.');
            return self::FAILURE;
        }

        $resultado = $auditoria->auditar($empresa, $inicio, $fim);
        $this->line("Empresa #{$empresa->id}; período {$inicio->toDateString()} a {$fim->toDateString()}");
        $this->table(['Indicador', 'Quantidade'], [
            ['Documentos analisados', $resultado['total']],
            ['Snapshots completos', $resultado['completos']],
            ['Snapshots ausentes (legados)', $resultado['ausentes']],
            ['Snapshots inconsistentes', $resultado['inconsistentes']],
        ]);

        if ($resultado['documentos'] !== []) {
            $linhas = [];
            foreach ($resultado['documentos'] as $item) {
                $linhas[] = [$item['referencia'], $item['tipo'], $item['estado'], implode(' ', $item['problemas'])];
            }
            $this->table(['Documento', 'Tipo', 'Estado', 'Observações'], $linhas);
        }

        $this->warn('Auditoria informativa: não altera documentos, não preenche snapshots antigos e não certifica conformidade XSD/AGT.');

        return $resultado['inconsistentes'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function data(string $texto): ?Carbon
    {
        try {
            $data = Carbon::createFromFormat('Y-m-d', $texto);
        } catch (\\Throwable) {
            return null;
        }

        return $data && $data->format('Y-m-d') === $texto ? $data->startOfDay() : null;
    }
}
