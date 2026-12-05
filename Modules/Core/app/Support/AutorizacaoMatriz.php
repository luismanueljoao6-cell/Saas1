<?php

namespace Modules\Core\Support;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Inventário das rotas autenticadas e da verificação de autorização que cada uma
 * DECLARA NA ROTA (middleware). Não vê o que o controlador faz por dentro (Policy,
 * $this->authorize(), FormRequest::authorize()): "nenhuma" significa "sem verificação
 * declarada na rota", não "aberta".
 *
 * Classes, da mais forte para a mais fraca:
 *  - permissao: permission:/role_or_permission:/can:/api.permissao: (decide por permissão/Gate)
 *  - papel: papel:/role:                               (decide pelo NOME de um papel)
 *  - papel-negativo: papel.nao:                        (só exclui nomes de papéis)
 *  - nenhuma: só 'auth' (+ tenant, subscrição, ...)
 */
class AutorizacaoMatriz
{
    public const PERMISSAO = 'permissao';

    public const PAPEL = 'papel';

    public const PAPEL_NEGATIVO = 'papel-negativo';

    public const NENHUMA = 'nenhuma';

    public const CAMINHO_BASELINE = 'Modules/Core/tests/Fixtures/autorizacao-baseline.json';

    public function __construct(protected Router $router) {}

    /**
     * @return list<array{chave: string, metodos: string, uri: string, nome: ?string, modulo: string, protecao: string, detalhe: string}>
     */
    public function linhas(): array
    {
        $linhas = [];

        foreach ($this->router->getRoutes()->getRoutes() as $rota) {
            $middleware = $this->middleware($rota);

            if (! $this->exigeAutenticacao($middleware)) {
                continue;
            }

            [$protecao, $detalhe] = $this->classificar($middleware);
            $metodos = implode('|', array_values(array_diff($rota->methods(), ['HEAD'])));

            $linhas[] = [
                'chave' => $metodos.' '.$rota->uri(),
                'metodos' => $metodos,
                'uri' => $rota->uri(),
                'nome' => $rota->getName(),
                'modulo' => $this->modulo($rota),
                'protecao' => $protecao,
                'detalhe' => $detalhe,
            ];
        }

        usort(
            $linhas,
            fn (array $a, array $b): int => [$a['modulo'], $a['uri'], $a['metodos']] <=> [$b['modulo'], $b['uri'], $b['metodos']],
        );

        return $linhas;
    }

    /**
     * Rotas autenticadas SEM permissão: chave ("GET uri") => classe. É o que a baseline guarda.
     *
     * @return array<string, string>
     */
    public function semPermissao(): array
    {
        $resultado = [];

        foreach ($this->linhas() as $linha) {
            if ($linha['protecao'] !== self::PERMISSAO) {
                $resultado[$linha['chave']] = $linha['protecao'];
            }
        }

        ksort($resultado);

        return $resultado;
    }

    /** @return array<string, string> */
    public function baseline(?string $caminho = null): array
    {
        $caminho ??= base_path(self::CAMINHO_BASELINE);

        if (! is_file($caminho)) {
            throw new RuntimeException("Baseline de autorização em falta: {$caminho}. Corre: php artisan core:autorizacao-matriz --atualizar-baseline");
        }

        $dados = json_decode((string) file_get_contents($caminho), true, 512, JSON_THROW_ON_ERROR);

        return is_array($dados) ? $dados : [];
    }

    public function guardarBaseline(?string $caminho = null): void
    {
        $caminho ??= base_path(self::CAMINHO_BASELINE);

        if (! is_dir(dirname($caminho))) {
            mkdir(dirname($caminho), 0775, true);
        }

        $dados = $this->semPermissao();

        file_put_contents(
            $caminho,
            json_encode($dados === [] ? new stdClass : $dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n",
        );
    }

    /**
     * @param  list<array{modulo: string, protecao: string}>  $linhas
     * @return array<string, array{permissao: int, papel: int, 'papel-negativo': int, nenhuma: int, total: int}>
     */
    public static function resumo(array $linhas): array
    {
        $resumo = [];

        foreach ($linhas as $linha) {
            $resumo[$linha['modulo']] ??= [self::PERMISSAO => 0, self::PAPEL => 0, self::PAPEL_NEGATIVO => 0, self::NENHUMA => 0, 'total' => 0];
            $resumo[$linha['modulo']][$linha['protecao']]++;
            $resumo[$linha['modulo']]['total']++;
        }

        ksort($resumo);

        return $resumo;
    }

    /** @return list<string> */
    protected function middleware(Route $rota): array
    {
        try {
            $middleware = $rota->gatherMiddleware();
        } catch (Throwable) {
            // Controlador que não se consegue instanciar: fica só o middleware declarado na rota.
            $middleware = $rota->middleware();
        }

        return array_values(array_filter($middleware, 'is_string'));
    }

    /** @param  list<string>  $middleware */
    protected function exigeAutenticacao(array $middleware): bool
    {
        foreach ($middleware as $m) {
            if ($m === 'auth' || str_starts_with($m, 'auth:') || $m === Authenticate::class || str_starts_with($m, Authenticate::class.':')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $middleware
     * @return array{0: string, 1: string} [classe, detalhe]
     */
    protected function classificar(array $middleware): array
    {
        $com = fn (array $prefixos): array => array_values(array_filter(
            $middleware,
            fn (string $m): bool => array_reduce($prefixos, fn (bool $achou, string $p): bool => $achou || str_starts_with($m, $p), false),
        ));

        if (($permissoes = $com(['permission:', 'role_or_permission:', 'can:', 'acesso:', 'api.permissao:'])) !== []) {
            return [self::PERMISSAO, implode(' ', $permissoes)];
        }

        if (($papeis = $com(['papel:', 'role:'])) !== []) {
            return [self::PAPEL, implode(' ', $papeis)];
        }

        if (($negativos = $com(['papel.nao:'])) !== []) {
            return [self::PAPEL_NEGATIVO, implode(' ', $negativos)];
        }

        return [self::NENHUMA, ''];
    }

    protected function modulo(Route $rota): string
    {
        if (preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $rota->getActionName(), $m) === 1) {
            return strtolower($m[1]);
        }

        // Route::view() e closures: o prefixo do nome da rota (core.subscricao.expirada => core).
        $nome = $rota->getName();

        return $nome !== null && $nome !== '' ? explode('.', $nome)[0] : 'app';
    }
}
