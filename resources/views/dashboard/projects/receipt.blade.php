<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Reçu {{ $payment->number }} · {{ $project->client_label }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        /* A printable receipt: plain black on white, A4, no admin chrome */
        :root { --ink: #17191c; --muted: #4b5159; --line: #dfe2e6; --focus: #2456d3; --paper: #fff; --page: #f4f5f7; --font: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        * { box-sizing: border-box; }
        html, body { overflow-x: clip; }
        body { margin: 0; padding: 2rem 1rem; background: var(--page); color: var(--ink); font: 16px/1.5 var(--font); }
        .sheet { max-width: 760px; margin: 0 auto; padding: 3rem; background: var(--paper); border: 1px solid var(--line); }
        header { display: flex; justify-content: space-between; gap: 2rem; flex-wrap: wrap; padding-bottom: 1.5rem; border-bottom: 2px solid var(--ink); }
        .brand b { display: block; font-size: 1.5rem; }
        .brand span, .meta span { display: block; color: var(--muted); font-size: 0.95rem; }
        .meta { text-align: right; }
        .meta h1 { margin: 0 0 0.25rem; font-size: 1.6rem; }
        .parties { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 2rem; margin: 2rem 0; }
        .parties h2 { margin: 0 0 0.35rem; font-size: 0.95rem; color: var(--muted); font-weight: 500; }
        .parties p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 0.75rem 0; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { font-weight: 500; color: var(--muted); }
        td.num, th.num { text-align: right; white-space: nowrap; }
        .total td { font-size: 1.35rem; font-weight: 700; border-bottom: 2px solid var(--ink); }
        .balance { margin-top: 1.5rem; display: grid; gap: 0.3rem; justify-content: end; text-align: right; }
        .balance b { font-weight: 700; }
        footer { margin-top: 3rem; color: var(--muted); font-size: 0.9rem; }
        .print { display: flex; justify-content: center; gap: 0.75rem; margin: 1.5rem auto 0; max-width: 760px; }
        .print button, .print a { font: inherit; padding: 0.6rem 1.2rem; border-radius: 8px; border: 1px solid var(--ink); background: var(--ink); color: var(--paper); cursor: pointer; text-decoration: none; }
        .print a { background: transparent; color: var(--ink); }
        .print button:focus-visible, .print a:focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
        @media (max-width: 560px) { .sheet { padding: 1.5rem; } .meta { text-align: left; } .parties { grid-template-columns: minmax(0, 1fr); } }
        @media print { body { background: var(--paper); padding: 0; } .sheet { border: 0; padding: 0; } .print { display: none; } }
    </style>
</head>
<body>
    <main class="sheet">
        <header>
            <div class="brand">
                <b>Boreil Fobasso, FobsDev</b>
                <span>Développement web et mobile</span>
                <span>contact@fobs.dev, +237 690 383 299</span>
                <span>fobs.dev</span>
            </div>
            <div class="meta">
                <h1>Reçu de paiement</h1>
                <span>N° {{ $payment->number }}</span>
                <span>Le {{ $payment->paid_on->locale('fr')->isoFormat('D MMMM YYYY') }}</span>
            </div>
        </header>

        <section class="parties">
            <div>
                <h2>Reçu de</h2>
                <p><strong>{{ $project->client_label }}</strong></p>
                @if($project->client_phone)<p>{{ $project->client_phone }}</p>@endif
                @if($project->client_email)<p>{{ $project->client_email }}</p>@endif
            </div>
            <div>
                <h2>Pour</h2>
                <p>{{ $project->title }}</p>
            </div>
        </section>

        <table>
            <thead><tr><th>Description</th><th>Moyen de paiement</th><th class="num">Montant</th></tr></thead>
            <tbody>
                <tr><td>{{ $payment->note ?: 'Paiement pour '.$project->title }}</td><td>{{ $payment->method_label }}</td><td class="num">{{ money($payment->amount) }}</td></tr>
                <tr class="total"><td colspan="2">Total reçu</td><td class="num">{{ money($payment->amount) }}</td></tr>
            </tbody>
        </table>

        @if($project->amount > 0)
            <div class="balance">
                <span>Prix convenu : {{ money($project->amount) }}</span>
                <span>Total payé à ce jour : {{ money($paidSoFar) }}</span>
                <span>Reste à payer : <b>{{ money(max(0, $project->amount - $paidSoFar)) }}</b></span>
            </div>
        @endif

        <footer>Merci pour votre confiance. Ce reçu confirme le paiement indiqué ci-dessus.</footer>
    </main>
    <div class="print">
        <button type="button" onclick="window.print()">Imprimer ou enregistrer en PDF</button>
        <a href="{{ route('dashboard.projects.show', $project) }}">Retour au projet</a>
    </div>
</body>
</html>
