<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Filament\Resources\Deals\Concerns\InteractsWithDealProductPicker;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Deal;
use App\Services\DealService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CreateDeal extends CreateRecord
{
    use InteractsWithDealProductPicker;

    protected static string $resource = DealResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $items = $data['items'] ?? [];
        $reserveNow = (bool) ($data['reserve_now'] ?? false);
        $reserveUntil = $data['reserve_until'] ?? now()->addDays(Deal::DEFAULT_RESERVE_DAYS);

        unset($data['items'], $data['reserve_now'], $data['reserve_until']);

        return app(DealService::class)->create(
            $data,
            $items,
            $reserveNow ? Carbon::parse($reserveUntil) : null
        );
    }

    protected function getRedirectUrl(): string
    {
        return DealResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
