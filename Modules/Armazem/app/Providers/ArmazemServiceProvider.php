<?php

namespace Modules\Armazem\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Armazem\Support\PapeisArmazem;
use Modules\Core\Services\MenuRegistry;
use Modules\Core\Services\TenantProvisionerRegistry;
use Modules\Core\Support\Acesso;

class ArmazemServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'armazem');
        $this->app->register(RouteServiceProvider::class);

        // O Armazém acompanha o serviço de Faturação e é provisionado
        // automaticamente no registo, ativação ou reparação do serviço.
        $this->app->make(TenantProvisionerRegistry::class)->register(
            'armazem',
            fn (int $empresaId) => PapeisArmazem::provisionar($empresaId),
            servico: 'faturacao',
        );

        $menu = $this->app->make(MenuRegistry::class);
        $podeConsultar = fn () => Acesso::podeAlguma(auth()->user(), PapeisArmazem::PERMISSOES);

        $menu->adicionar('armazem.index', 'Armazéns', 46, null, $podeConsultar);
        $menu->adicionar('armazem.transferencias.index', 'Transferências', 47, null, $podeConsultar);
        $menu->adicionar('armazem.inventarios.index', 'Inventários', 48, null, $podeConsultar);
        $menu->adicionar(
            'armazem.relatorios.stock',
            'Relatórios de stock',
            49,
            null,
            fn () => auth()->user()?->can('armazem.stock.relatorios.ver') ?? false,
        );
    }
}
