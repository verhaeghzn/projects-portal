<?php

namespace App\Filament\Resources\ApiClients\Pages;

use App\Filament\Resources\ApiClients\ApiClientResource;
use App\Models\ApiClient;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateApiClient extends CreateRecord
{
    protected static string $resource = ApiClientResource::class;

    protected ?string $issuedPlainToken = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $issued = ApiClient::issueToken();
        $this->issuedPlainToken = $issued['plain'];

        $data['token_hash'] = $issued['token_hash'];
        $data['token_prefix'] = $issued['token_prefix'];
        $data['created_by_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        session()->flash('api_client_plain_token', [
            'id' => $this->getRecord()->getKey(),
            'token' => $this->issuedPlainToken,
        ]);
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('API token created')
            ->body('Copy the token on the next screen. It will not be shown again.');
    }
}
