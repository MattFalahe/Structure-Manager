{{-- Every plugin Structure Manager works with and whether this server has
     it: the crucial ones, a divider, then the optional ones. --}}
@php
    $about = [
        'manager-core' => [
            'icon' => 'fa-network-wired',
            'url' => 'https://github.com/MattFalahe/manager-core',
            'text' => 'The hub of the plugin ecosystem. It carries events and data between the plugins, so each one can use what the others know.',
            'here' => 'Alerts within minutes from its fast ESI poll, reminders before each Structure Board timer, and the prices behind Fuel Economics. Through it Structure Manager tells the other plugins about attacks, timers, losses, low fuel and structures changing hands, and answers when they ask for structure compliance or fuel costs. Without it Structure Manager\'s own alerts, Structure Board and fuel tracking work the same, and nothing is shared.',
        ],
        'mining-manager' => [
            'icon' => 'fa-gem',
            'url' => 'https://github.com/MattFalahe/Mining-Manager',
            'text' => 'Moon mining, extractions and mining taxes for your corporation.',
            'here' => 'Extraction at Risk and Extraction Lost alerts for a refinery with a pull under way. From Mining Manager 2.0.5 its Extraction Simulator prices refinery and Metenox fuel through Structure Manager, and from 3.0.2 a refinery you hand to another corporation stops its pull and is taxed up to the transfer. It reaches all of it through Manager Core.',
        ],
        'seat-broadcast' => [
            'icon' => 'fa-bullhorn',
            'url' => 'https://github.com/MattFalahe/SeAT-Discord-Pings',
            'text' => 'Sends pings and broadcasts from SeAT to Discord, plans fleets on its FC Opportunities board, and keeps a list of your Discord roles with their colours.',
            'here' => 'Every Structure Board timer reaches its FC Opportunities board through Manager Core, and from SeAT Broadcast 2.0.2 it can be held to your Structure Board permissions. Settings here lists its Discord roles to pick from for notifications and webhooks, which needs no Manager Core; SeAT Connector does the same, so one of the two is enough for that.',
        ],
        'hr-manager' => [
            'icon' => 'fa-users',
            'url' => 'https://github.com/MattFalahe/HR-Manager',
            'text' => 'Follows your members and applicants: who is active, who has gone quiet, and what each one gives back to the corporation.',
            'here' => 'Its Corp Health shows each Upwell structure against the doctrine set here, read through Manager Core. Structure Manager owns the doctrines; HR Manager shows how your structures compare.',
        ],
        'buyback-manager' => [
            'icon' => 'fa-shopping-cart',
            'url' => 'https://github.com/MattFalahe/Buyback-Manager',
            'text' => 'Runs your corporation\'s buyback program: appraisals, contracts and payouts.',
            'here' => 'Structure Compliance\'s Appraise button sends what a structure is missing straight to its appraisal page.',
        ],
        'seat-connector' => [
            'icon' => 'fa-plug',
            'url' => 'https://github.com/zenobio93/seat-connector',
            'text' => 'Links SeAT to your Discord server and knows its roles.',
            'here' => 'Settings lists those roles to pick from for notifications and webhooks. SeAT Broadcast does the same, so one of the two is enough, and the older Warlof Discord connector works too.',
        ],
    ];
    $groups = [
        'crucial' => ['Crucial', 'Needed for full functionality.'],
        'optional' => ['Optional', 'Each adds to one feature. Structure Manager works without them.'],
    ];
    $inGroup = array_count_values(array_column($ecosystem['plugins'], 'role'));
@endphp
<div class="help-card">
    <h3><i class="fas fa-puzzle-piece"></i> Plugins &amp; Ecosystem</h3>
    <p>Structure Manager works on its own. These plugins add to it, and each one says whether this server has it, checked when this page opens.</p>

    @foreach($groups as $role => [$title, $line])
        @if(!$loop->first)
            <hr class="eco-divider">
        @endif
        <h4 class="eco-group">{{ $title }}</h4>
        <p class="eco-group-line">{{ ($inGroup[$role] ?? 0) > 0 ? $line : 'None.' }}</p>
        @foreach($ecosystem['plugins'] as $key => $plugin)
            @continue($plugin['role'] !== $role)
            <div class="eco-plugin">
                <div class="eco-plugin-head">
                    <i class="fas {{ $about[$key]['icon'] }}"></i>
                    <strong>{{ $plugin['name'] }}</strong>
                    <span class="eco-badges">
                        @foreach($plugin['badges'] as $badge)
                            <span class="badge badge-{{ $badge['tone'] }}{{ $badge['pulse'] ? ' eco-pulse' : '' }}">{{ $badge['label'] }}</span>
                        @endforeach
                    </span>
                </div>
                <p>{{ $about[$key]['text'] }}</p>
                <p><strong>In Structure Manager:</strong> {{ $about[$key]['here'] }}</p>
                <a href="{{ $about[$key]['url'] }}" target="_blank" rel="noopener" class="eco-link"><i class="fab fa-github"></i> {{ $plugin['name'] }} on GitHub</a>
            </div>
        @endforeach
    @endforeach
</div>
