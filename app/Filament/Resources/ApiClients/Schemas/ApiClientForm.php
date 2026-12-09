<?php

namespace App\Filament\Resources\ApiClients\Schemas;

use App\Models\ApiClient;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ApiClientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Machine user')
                    ->helperText('The machine-to-machine user this token identifies, for example the MechE app.')
                    ->required()
                    ->maxLength(255)
                    ->unique(ApiClient::class, 'name', ignoreRecord: true),

                Textarea::make('notes')
                    ->label('Notes')
                    ->helperText('Where this token is used. Visible only to administrators.')
                    ->rows(3)
                    ->maxLength(2000),

                TextInput::make('token_prefix')
                    ->label('Token')
                    ->helperText('Only the start of the token is shown. Rotate the token to issue a new secret.')
                    ->disabled()
                    ->dehydrated(false)
                    ->hiddenOn('create'),
            ]);
    }
}
