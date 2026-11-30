{{-- Shown only to someone who can actually open Settings and fix it: a banner
     you cannot act on is clutter, and command-board.admin is not enough
     because the settings route needs structure-manager.admin. It clears as
     soon as a decision is saved, including a decision that nothing here is
     sensitive, and it is deliberately not dismissible: the plugin notifies
     rather than letting an alert be waved away. Included by both board
     views, so the wording cannot drift between them. --}}
@if(!empty($sensitiveNeedsSetup))
    <div class="alert" style="background: rgba(224, 168, 0, 0.12); border-left: 4px solid #e0a800; color: #e9d8a6;">
        <i class="fas fa-user-shield"></i>
        <strong>Admin action required: choose which events are sensitive.</strong>
        Nothing is treated as sensitive until you decide, so every event on this board
        shows to anyone who can see it. Different corporations treat the same event very
        differently, so the plugin asks rather than guessing.
        <a href="{{ route('structure-manager.settings') }}#board" style="color:#ffd966; text-decoration:underline;">
            Set it in Settings, Structure Board
        </a>.
    </div>
@endif
