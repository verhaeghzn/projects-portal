<?php

namespace App\Filament\Pages;

use App\Models\Project;
use App\Models\ProjectSearchLog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProjectSearchStatistics extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Projects';

    protected static ?string $navigationLabel = 'Search statistics';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.project-search-statistics';

    public function getTitle(): string|Htmlable
    {
        return 'Project search statistics';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('viewAny', Project::class);
    }

    public function table(Table $table): Table
    {
        $retentionDays = max(1, (int) config('ai.project_search.search_log_retention_days', 120));

        return $table
            ->query(fn (): Builder => ProjectSearchLog::query()
                ->where('created_at', '>=', now()->subDays($retentionDays))
                ->latest('created_at'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime('j M Y, H:i')
                    ->sortable(),
                TextColumn::make('query')
                    ->label('Query')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('thesis_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'bachelor_thesis' => 'Bachelor',
                        'master_thesis' => 'Master',
                        default => $state ?: '—',
                    }),
                TextColumn::make('division_slug')
                    ->label('Division')
                    ->placeholder('All'),
                TextColumn::make('result_count')
                    ->label('Results')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('duration_ms')
                    ->label('Duration')
                    ->formatStateUsing(fn (int $state): string => $state.' ms')
                    ->sortable(),
                IconColumn::make('used_semantic')
                    ->label('Semantic')
                    ->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 100]);
    }
}
