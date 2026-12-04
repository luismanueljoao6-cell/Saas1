<?php

namespace Modules\\Core\\Console\\Commands;

use Illuminate\\Console\\Command;
use Illuminate\\Contracts\\Encryption\\DecryptException;
use Illuminate\\Encryption\\Encrypter;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Log;
use Modules\\Core\\Services\\SecretStorage;

class RecifrarSegredosCommand extends Command
{
    protected $signature = 'core:segredos-recifrar
        {--empresa= : ID de uma só empresa (omissão: todas)}
        {--simular : Só verifica o que seria recifrado, sem escrever nada}';

    protected $description = 'Recifra os segredos das empresas com a chave atual depois de uma rotação do APP_KEY';

    public function handle(SecretStorage $segredos): int
    {
        $opcao = $this->option('empresa');

        if ($opcao !== null && (! ctype_digit((string) $opcao) || (int) $opcao < 1)) {
            $this->error('O ID da empresa tem de ser um inteiro positivo.');

            return self::FAILURE;
        }

        // Este cifrador contém APENAS a chave atual. A facade Crypt também aceita
        // APP_PREVIOUS_KEYS e é usada só como fallback para payloads antigos.
        $cifradorAtual = new Encrypter(Crypt::getKey(), (string) config('app.cipher'));
        $simular = (bool) $this->option('simular');
        $verificados = 0;
        $recifrados = 0;
        $impressoesAtualizadas = 0;
        $ignorados = 0;
        $falhas = [];

        DB::table('empresa_segredos')
            ->select('id')
            ->whereNotNull('valor')
            ->when($opcao !== null, fn ($consulta) => $consulta->where('empresa_id', (int) $opcao))
            ->chunkById(100, function ($ids) use (
                $segredos,
                $cifradorAtual,
                $simular,
                &$verificados,
                &$recifrados,
                &$impressoesAtualizadas,
                &$ignorados,
                &$falhas,
            ): void {
                foreach ($ids as $item) {
                    // Relê e bloqueia dentro da transação: uma revogação concorrente
                    // não pode ser anulada por uma leitura antiga do chunk.
                    $resultado = DB::transaction(function () use ($item, $segredos, $cifradorAtual, $simular): string {
                        $linha = DB::table('empresa_segredos')
                            ->where('id', $item->id)
                            ->lockForUpdate()
                            ->first();

                        if ($linha === null || $linha->valor === null) {
                            return 'ignorado';
                        }

                        try {
                            $claro = $cifradorAtual->decryptString($linha->valor);
                            $jaUsaChaveAtual = true;
                        } catch (DecryptException) {
                            try {
                                // A facade tenta a chave atual e as chaves anteriores configuradas.
                                $claro = Crypt::decryptString($linha->valor);
                                $jaUsaChaveAtual = false;
                            } catch (DecryptException) {
                                return 'falha:'.$linha->id;
                            }
                        }

                        $impressao = $segredos->impressao($claro);
                        $impressaoMudou = ! hash_equals((string) $linha->impressao, $impressao);

                        if ($jaUsaChaveAtual && ! $impressaoMudou) {
                            return 'ignorado';
                        }

                        if ($simular) {
                            return $jaUsaChaveAtual ? 'impressao' : 'recifrar';
                        }

                        $alteracoes = [
                            'impressao' => $impressao,
                            'updated_at' => now(),
                        ];

                        if (! $jaUsaChaveAtual) {
                            $alteracoes['valor'] = Crypt::encryptString($claro);
                        }

                        DB::table('empresa_segredos')->where('id', $linha->id)->update($alteracoes);

                        return $jaUsaChaveAtual ? 'impressao' : 'recifrar';
                    });

                    $verificados++;

                    if ($resultado === 'recifrar') {
                        $recifrados++;
                    } elseif ($resultado === 'impressao') {
                        $impressoesAtualizadas++;
                    } elseif ($resultado === 'ignorado') {
                        $ignorados++;
                    } elseif (str_starts_with($resultado, 'falha:')) {
                        $falhas[] = (int) substr($resultado, 6);
                    }
                }
            });

        $this->info(
            "Segredos verificados: {$verificados}. Recifrados: {$recifrados}. ".
            "Impressões atualizadas: {$impressoesAtualizadas}. Ignorados: {$ignorados}. Falhas: ".count($falhas).'.'
        );

        if ($falhas !== []) {
            $this->error(
                'Nenhuma chave configurada decifra os registos com ID: '.implode(', ', $falhas).
                '. Os registos foram mantidos intactos; confirma APP_KEY e APP_PREVIOUS_KEYS.'
            );
        }

        if (! $simular) {
            Log::notice('Rotação dos segredos concluída.', [
                'verificados' => $verificados,
                'recifrados' => $recifrados,
                'impressoes_atualizadas' => $impressoesAtualizadas,
                'ignorados' => $ignorados,
                'falhas' => count($falhas),
            ]);
        }

        return $falhas === [] ? self::SUCCESS : self::FAILURE;
    }
}
