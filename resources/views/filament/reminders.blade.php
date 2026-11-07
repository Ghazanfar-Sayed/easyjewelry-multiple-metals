{{--
  Added after the port — the reminder box of the Filament topbar, the same reminders the classic
  navbar shows (App\Services\UpcomingReminders).

    Wide screens    the nearest three in the bar; past three, "Show more" opens the rest in a panel
    Narrow screens  a bell with the count; its panel lists the nearest three, then "Show more"

  Which of the two shows is decided in ej-filament-layout.css. Rendered into
  PanelsRenderHook::GLOBAL_SEARCH_BEFORE by App\Providers\Filament\AdminPanelProvider.
--}}
@php
    use App\Filament\Resources\Reminders\ReminderResource;
    use App\Services\UpcomingReminders;
    use Filament\Support\Icons\Heroicon;

    $reminders = UpcomingReminders::all();
    $hiddenCount = max(0, count($reminders) - UpcomingReminders::VISIBLE);
    $showMore = 'Show more ('.$hiddenCount.')';

    // Same as the classic navbar: every role sees the reminders, only some may open the list.
    $remindersUrl = ReminderResource::canAccess() ? ReminderResource::getUrl('index') : null;
@endphp

<div
    class="ej-reminders"
    x-data="{ open: false, expanded: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
>
    <div class="ej-reminders__box" role="group" aria-label="Upcoming reminders">
        <x-filament::icon :icon="Heroicon::OutlinedBell" class="ej-reminders__icon" />

        @forelse (array_slice($reminders, 0, UpcomingReminders::VISIBLE) as $reminder)
            <a @if ($remindersUrl) href="{{ $remindersUrl }}" @endif
               class="ej-reminders__chip @if ($reminder->urgent) ej-reminders--urgent @endif"
               title="{{ $reminder->days.' - Due: '.$reminder->date.' - '.$reminder->memo }}">
                <span class="ej-reminders__days">{{ $reminder->days }}</span>
                <span class="ej-reminders__memo">{{ $reminder->memo }}</span>
            </a>
        @empty
            <span class="ej-reminders__none">No upcoming reminders</span>
        @endforelse

        @if ($hiddenCount)
            <button type="button" class="ej-reminders__more"
                    x-on:click="open = !open; expanded = open"
                    :aria-expanded="open ? 'true' : 'false'"
                    x-text="open ? 'Show less' : @js($showMore)">{{ $showMore }}</button>
        @endif
    </div>

    <x-filament::icon-button
        color="gray"
        :icon="Heroicon::OutlinedBell"
        icon-size="lg"
        label="Upcoming reminders"
        :badge="count($reminders) ?: null"
        :badge-color="($reminders[0]->urgent ?? false) ? 'danger' : 'warning'"
        x-on:click="open = !open"
        x-bind:aria-expanded="open ? 'true' : 'false'"
        class="ej-reminders__bell"
    />

    <div class="ej-reminders__panel" x-show="open" x-cloak>
        <div class="ej-reminders__panel-head">
            <span>Upcoming reminders</span><small>{{ count($reminders) }}</small>
        </div>

        @if ($reminders)
            <ul class="ej-reminders__list">
                @foreach ($reminders as $index => $reminder)
                    <li @class(['ej-reminders__row', 'ej-reminders__row--nearest' => $index < UpcomingReminders::VISIBLE])
                        @if ($index >= UpcomingReminders::VISIBLE) x-show="expanded" x-cloak @endif>
                        <a @if ($remindersUrl) href="{{ $remindersUrl }}" @endif
                           class="ej-reminders__item @if ($reminder->urgent) ej-reminders--urgent @endif">
                            <span class="ej-reminders__days">{{ $reminder->days }}</span>
                            <span class="ej-reminders__date">{{ $reminder->date }}</span>
                            <span class="ej-reminders__text">{{ $reminder->memo }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="ej-reminders__none">No upcoming reminders</p>
        @endif

        @if ($hiddenCount)
            <button type="button" class="ej-reminders__toggle"
                    x-on:click="expanded = !expanded"
                    :aria-expanded="expanded ? 'true' : 'false'"
                    x-text="expanded ? 'Show less' : @js($showMore)">{{ $showMore }}</button>
        @endif

        @if ($remindersUrl)
            <a href="{{ $remindersUrl }}" class="ej-reminders__all">View all reminders</a>
        @endif
    </div>
</div>
