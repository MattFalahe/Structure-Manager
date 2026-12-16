{{-- Features that need another plugin get boxes of their own, so a missing
     plugin shows on the feature it takes away. Red: a crucial plugin is
     missing, or the connection to it is not built yet. Yellow: only an
     optional one is missing. --}}
@php
    $hub = $ecosystem['hub'];
    $hubFrom = \StructureManager\Services\Ecosystem\PluginStatus::HUB_EVENTS_FROM;
    $boxes = [
        'fast-alerts' => [
            'icon' => 'fa-bolt',
            'title' => 'Alerts within minutes',
            'text' => 'Manager Core reads in-game notifications from ESI on its own fast poll, so attack, reinforcement and sovereignty alerts reach Discord within minutes of EVE sending them.',
            'until' => 'Until then the alerts come from the notifications SeAT stores, as SeAT refreshes them.',
            'new' => false,
        ],
        'pre-timer' => [
            'icon' => 'fa-hourglass-half',
            'title' => 'Reminders before a timer',
            'text' => 'Reminders 24 hours, 6 hours and 1 hour before a timer on the Structure Board comes out, through the webhooks you bind to each kind of timer.',
            'until' => 'Until then the Structure Board still shows every timer, without the reminders.',
            'new' => false,
        ],
        'fuel-economics' => [
            'icon' => 'fa-coins',
            'title' => 'Fuel Economics',
            'text' => 'What your structures\' fuel costs in ISK, by system, by structure and by fuel type, priced from Manager Core\'s market prices.',
            'until' => 'Until then the page is hidden, and fuel is tracked in blocks and days as usual.',
            'new' => false,
        ],
        'mining-alerts' => [
            'icon' => 'fa-gem',
            'title' => 'Extraction alerts in Mining Manager',
            'text' => 'When a refinery with a moon pull under way runs low on fuel, is reinforced or is destroyed, Mining Manager posts Extraction at Risk or Extraction Lost for that pull.',
            'until' => 'Until then Structure Manager\'s own alerts still go out.',
            'new' => false,
        ],
        'mining-transfers' => [
            'icon' => 'fa-exchange-alt',
            'title' => 'Refineries handed over',
            'text' => 'When you hand a refinery to another corporation, Mining Manager stops waiting on the pull it was running and taxes the mining done there up to the transfer.',
            'until' => 'Until then Mining Manager does not hear about the transfer.',
            'new' => true,
        ],
        'mining-fuel' => [
            'icon' => 'fa-gas-pump',
            'title' => 'Fuel costs in Mining Manager',
            'text' => 'Mining Manager\'s Extraction Simulator sets a refinery\'s Moon Drill fuel and a Metenox\'s fuel against what each would earn, priced as on the Fuel Economics page.',
            'until' => 'Until then Mining Manager works out a moon\'s income without Structure Manager\'s fuel costs.',
            'new' => true,
        ],
        'broadcast-timers' => [
            'icon' => 'fa-bullhorn',
            'title' => 'Timers in SeAT Broadcast',
            'text' => 'Every Structure Board timer reaches SeAT Broadcast\'s FC Opportunities board as it changes, with the corporation and role gate set on it.',
            'until' => 'Until then the timers stay on Structure Manager\'s own board.',
            'new' => false,
        ],
        'broadcast-permissions' => [
            'icon' => 'fa-user-lock',
            'title' => 'Your permissions in SeAT Broadcast',
            'text' => 'With Require Structure Manager permissions in other plugins switched on under Settings, Structure Board, SeAT Broadcast shows a timer only to someone who could see it here.',
            'until' => 'Until then SeAT Broadcast holds its board to its own permission.',
            'new' => true,
        ],
        'hr-compliance' => [
            'icon' => 'fa-clipboard-check',
            'title' => 'Structure Compliance in HR Manager',
            'text' => 'HR Manager\'s Corp Health shows each Upwell structure against the doctrine set here, slot by slot.',
            'until' => 'Until then the compliance reports stay on Structure Manager\'s own pages.',
            'new' => false,
        ],
        'buyback-appraise' => [
            'icon' => 'fa-shopping-cart',
            'title' => 'Appraise in Buyback Manager',
            'text' => 'Structure Compliance\'s Appraise button sends what a structure is missing straight to Buyback Manager\'s appraisal page.',
            'until' => 'Until then the Copy buttons give the same list as EVE multibuy text.',
            'new' => false,
        ],
        'role-names' => [
            'icon' => 'fa-user-tag',
            'title' => 'Roles picked by name',
            'text' => 'Settings lists your Discord roles to pick from for each notification and webhook, instead of a role ID typed by hand.',
            'until' => 'Until then, type a role as its ID.',
            'new' => false,
        ],
    ];
@endphp
<h4 class="eco-heading"><i class="fas fa-project-diagram"></i> With other plugins</h4>
<p>These need another plugin. <a href="#plugins" data-goto="plugins">Plugins &amp; Ecosystem</a> says what each one adds and whether this server has it.</p>
<div class="feature-grid">
    <div class="feature-item eco-box eco-hub eco-{{ $hub['state'] }}{{ $hub['state'] !== 'on' ? ' eco-pulse' : '' }}">
        @if($hub['banner'])
            <span class="eco-banner">{{ $hub['banner'] }}</span>
        @endif
        <i class="fas fa-network-wired"></i>
        <h5>Manager Core: The Ecosystem Era</h5>
        <p>Manager Core links the plugins: what happens in one reaches the others, one can ask another for what it knows, and they share prices instead of each fetching its own.</p>
        <p>Through it, Structure Manager tells the other plugins about attacks, timers, losses, low fuel and structures changing hands, and answers when one asks for a corporation's structure compliance or what a planned structure would burn.</p>
        @if(!$hub['installed'])
            <p class="eco-note">Manager Core is not installed on this server. Structure Manager's own alerts, Structure Board and fuel tracking work the same without it.</p>
        @elseif(!$hub['events'])
            <p class="eco-note">This server's Manager Core is older than {{ $hubFrom }}, the first that knows every event this release sends. The events still go out, but update it so the two agree.</p>
        @endif
    </div>
    @foreach($boxes as $key => $box)
        @php($state = $ecosystem['features'][$key])
        <div class="feature-item eco-box eco-{{ $state['state'] }}{{ $state['state'] !== 'on' ? ' eco-pulse' : '' }}">
            @if($state['banner'])
                <span class="eco-banner">{{ $state['banner'] }}</span>
            @endif
            <i class="fas {{ $box['icon'] }}"></i>
            <h5>{{ $box['title'] }}
                @if($box['new'])
                    <span class="sm-new-badge">New</span>
                @endif
            </h5>
            <p>{{ $box['text'] }}</p>
            @if($state['state'] === 'on')
                <span class="badge badge-success eco-tag">With {{ $state['using'] }}</span>
            @else
                <p class="eco-note">Needs {{ $state['needs'] }}. {{ $box['until'] }}</p>
            @endif
        </div>
    @endforeach
</div>
