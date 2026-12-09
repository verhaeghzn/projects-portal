<?php

namespace App\Livewire;

use App\Helpers\SamlHelper;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SurfConextProfileSection extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    public static function getSort(): int
    {
        return 50;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('SURF Conext'))
                    ->description(__('Sign in to the admin panel with your TU/e account.'))
                    ->aside()
                    ->schema([
                        Text::make(fn (): string => $this->isConnected()
                            ? __('Your admin account is linked to SURF Conext. You can sign in with "Sign in with SURF Conext" on the login page.')
                            : __('Your admin account is not linked to SURF Conext. Use "Link SURF Conext" in the user menu (top right) to connect.')),
                        Actions::make([
                            Action::make('disconnect')
                                ->label(__('Disconnect SURF Conext'))
                                ->icon('heroicon-m-arrow-right-on-rectangle')
                                ->color('danger')
                                ->outlined()
                                ->requiresConfirmation()
                                ->modalHeading(__('Disconnect SURF Conext'))
                                ->modalDescription(__('Are you sure you want to disconnect SURF Conext? You can link it again later from the user menu.'))
                                ->modalSubmitActionLabel(__('Disconnect'))
                                ->visible(fn (): bool => $this->isConnected())
                                ->action(fn () => $this->disconnect()),
                        ])->key('surfConextActions'),
                    ]),
            ]);
    }

    public function disconnect(): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return;
        }

        $user->surf_id = null;
        $user->save();

        Notification::make()
            ->title(__('SURF Conext account disconnected. You can link it again from the user menu.'))
            ->success()
            ->send();
    }

    public function render(): View
    {
        return view('livewire.surf-conext-profile-section', [
            'showSection' => SamlHelper::isEnabled(),
        ]);
    }

    private function isConnected(): bool
    {
        $user = Auth::user();

        return $user instanceof User && ! empty($user->surf_id);
    }
}
