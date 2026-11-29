<?php

namespace App\Http\Controllers;

use App\Enums\TaxCondition;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Rules\ValidCuit;
use App\Support\Cuit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Todas las consultas pasan por el filtro de empresa: un id de otra empresa
 * responde 404, igual que uno que no existe.
 */
class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $customers = Customer::query()
            ->when($request->query('search'), fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(25);

        return CustomerResource::collection($customers);
    }

    public function store(Request $request): JsonResponse
    {
        $customer = Customer::create($this->validated($request));

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function show(int $customer): CustomerResource
    {
        return new CustomerResource(Customer::findOrFail($customer));
    }

    public function update(Request $request, int $customer): CustomerResource
    {
        $model = Customer::findOrFail($customer);
        $model->update($this->validated($request));

        return new CustomerResource($model);
    }

    public function destroy(int $customer): JsonResponse
    {
        $model = Customer::findOrFail($customer);

        if ($model->invoices()->exists()) {
            return response()->json(['message' => 'El cliente tiene facturas y no se puede borrar.'], 409);
        }

        $model->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'tax_condition' => ['required', Rule::enum(TaxCondition::class)],
            // Un responsable inscripto necesita CUIT; un consumidor final puede no tenerlo.
            'tax_id' => [
                Rule::requiredIf($request->input('tax_condition') !== TaxCondition::ConsumidorFinal->value),
                'nullable', 'string', new ValidCuit,
            ],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        if (! empty($data['tax_id'])) {
            $data['tax_id'] = Cuit::normalize($data['tax_id']);
        }

        return $data;
    }
}
