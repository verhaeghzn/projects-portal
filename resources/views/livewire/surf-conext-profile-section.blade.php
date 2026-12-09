<div>
    @if ($showSection)
        <form class="fi-sc-form">
            {{ $this->form }}
        </form>

        <x-filament-actions::modals />
    @endif
</div>
