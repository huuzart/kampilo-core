<!doctype html>
<html lang="nl">
<body>
<p>Omgeving <strong>{{ $environmentLabel }}</strong></p>
<h1>Ongewoon veel aanmeldpogingen</h1>
<p>In vijf minuten telde Kampilo <strong>{{ $attempts }} mislukte of geblokkeerde pogingen</strong> op deze installatie.</p>
<p>Van {{ $fromUtc }} tot {{ $untilUtc }} UTC.</p>
<ul>
<li>{{ $failed }} mislukte controles</li>
<li>{{ $blocked }} geblokkeerde pogingen</li>
<li>{{ $sources }} onderscheiden netwerkbronnen en {{ $targets }} ingevulde accountadressen voor zover meetbaar</li>
</ul>
<p>Het kan om een aanval gaan. Deze aantallen bewijzen geen inbraak. Meerdere mensen kunnen dezelfde internetverbinding gebruiken.</p>
<p>Open de vertrouwde beheerconsole en controleer het aanmeldrapport. Kijk ook naar onverwachte geslaagde aanmeldingen. Deel geen wachtwoorden of codes.</p>
<p>Bij een aanhoudende piek ontvang je ten vroegste over een halfuur een nieuwe melding.</p>
</body>
</html>
