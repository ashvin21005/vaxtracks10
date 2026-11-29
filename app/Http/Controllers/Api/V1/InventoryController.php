<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\VaccineInventoryResource;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Services\VaccineInventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'station' => ['nullable', 'integer', 'exists:health_stations,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = VaccineInventory::query()
            ->with(['healthStation', 'vaccineDefinition'])
            ->when(
                $request->user()->isBhw(),
                fn ($stocks) => $stocks->where('health_station_id', $request->user()->health_station_id ?: -1)
            )
            ->when(
                $request->user()->isCho() && $request->query('station'),
                fn ($stocks) => $stocks->where('health_station_id', $filters['station'])
            )
            ->when(trim($filters['search'] ?? '') !== '', function ($stocks) use ($filters) {
                $search = trim($filters['search']);
                $stocks->where('vaccine', 'like', "%{$search}%");
            })
            ->orderBy('vaccine');

        return VaccineInventoryResource::collection(
            $query->paginate($filters['per_page'] ?? 15)->withQueryString()
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'vaccine_id' => ['required', 'integer', Rule::exists('vaccines', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:100000'],
            'health_station_id' => ['required', 'integer', 'exists:health_stations,id'],
        ]);
        $stationId = $data['health_station_id'];
        $vaccine = Vaccine::findOrFail($data['vaccine_id']);
        [$stock, $created] = DB::transaction(function () use ($stationId, $vaccine, $data, $request) {
            $stock = VaccineInventory::where('vaccine_id', $vaccine->id)
                ->where('health_station_id', $stationId)
                ->lockForUpdate()
                ->first();
            $created = ! $stock;
            if (! $stock) {
                $stock = VaccineInventory::create([
                    'health_station_id' => $stationId,
                    'vaccine_id' => $vaccine->id,
                    'vaccine' => $vaccine->name,
                    'quantity' => 0,
                    'reorder_level' => $data['reorder_level'],
                ]);
            }
            $stock = app(VaccineInventoryService::class)->receiveStock(
                $stock,
                $data['quantity'],
                $request->user(),
                'API inventory replenishment'
            );

            return [$stock, $created];
        });

        return (new VaccineInventoryResource($stock->load(['healthStation', 'vaccineDefinition'])))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    public function adjust(Request $request, VaccineInventory $stock)
    {
        abort_unless($request->user()->isCho(), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['add'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $stock = DB::transaction(function () use ($stock, $data, $request) {
            $locked = VaccineInventory::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $locked = app(VaccineInventoryService::class)->receiveStock(
                $locked,
                $data['quantity'],
                $request->user(),
                'API inventory replenishment'
            );

            return $locked->fresh()->load(['healthStation', 'vaccineDefinition']);
        });

        return new VaccineInventoryResource($stock);
    }
}
