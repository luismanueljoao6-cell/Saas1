<?php

namespace Modules\Core\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Http\Resources\Api\EmpresaResumoResource;

class EmpresaApiController extends Controller
{
    public function show(Request $request): EmpresaResumoResource
    {
        $empresa = $request->user()
            ->empresa()
            ->firstOrFail();

        return new EmpresaResumoResource($empresa);
    }
}
