<nav class="segmented" aria-label="Affichage des prospects">
    <a href="{{ route('dashboard.leads.index') }}" class="btn" @unless($board) aria-current="page" @endunless><i class="bi bi-list-ul" aria-hidden="true"></i>Liste</a>
    <a href="{{ route('dashboard.leads.board') }}" class="btn" @if($board) aria-current="page" @endif><i class="bi bi-kanban" aria-hidden="true"></i>Tableau</a>
</nav>
