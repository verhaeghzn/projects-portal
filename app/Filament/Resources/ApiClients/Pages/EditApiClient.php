<?php

namespace App\Filament\Resources\ApiClients\Pages;

use App\Filament\Resources\ApiClients\ApiClientResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class EditApiClient extends EditRecord
{
    protected static string $resource = ApiClientResource::class;

    public ?string $plainToken = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $flashed = session('api_client_plain_token');

        if (is_array($flashed) && (int) ($flashed['id'] ?? 0) === (int) $this->getRecord()->getKey()) {
            $this->plainToken = $flashed['token'] ?? null;
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.api-clients.plain-token')
                    ->viewData(fn (): array => ['token' => $this->plainToken])
                    ->visible(fn (): bool => filled($this->plainToken)),
                $this->getFormContentComponent(),
                $this->getRelationManagersContentComponent(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rotate')
                ->label('Rotate token')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('The current token stops working immediately. The new token is shown once.')
                ->action(function (): void {
                    $plain = $this->getRecord()->rotateToken();

                    session()->flash('api_client_plain_token', [
                        'id' => $this->getRecord()->getKey(),
                        'token' => $plain,
                    ]);

                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('revoke')
                ->label('Revoke')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Requests that still send this token will be rejected.')
                ->visible(fn (): bool => ! $this->getRecord()->isRevoked())
                ->action(function (): void {
                    $this->getRecord()->update(['revoked_at' => now()]);
                    $this->record->refresh();

                    Notification::make()
                        ->title('Token revoked')
                        ->success()
                        ->send();
                }),
            Action::make('reactivate')
                ->label('Reactivate')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('The existing token will be accepted again. Rotate it instead if the secret may have leaked.')
                ->visible(fn (): bool => $this->getRecord()->isRevoked())
                ->action(function (): void {
                    $this->getRecord()->update(['revoked_at' => null]);
                    $this->record->refresh();

                    Notification::make()
                        ->title('Token reactivated')
                        ->success()
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}
