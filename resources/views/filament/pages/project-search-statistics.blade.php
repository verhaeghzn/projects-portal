<x-filament-panels::page>
    <p class="text-sm text-gray-600 mb-4">
        Student catalogue searches from the last {{ (int) config('ai.project_search.search_log_retention_days', 120) }} days.
        Queries are stored without student identity or IP address.
    </p>

    {{ $this->table }}
</x-filament-panels::page>
