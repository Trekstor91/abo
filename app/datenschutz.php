<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';
page_start('Datenschutz');
?>
<section class="narrow prose">
<h1>Datenschutz</h1>
<h2>Verantwortlich</h2>
<p><mark>[Fehlt: Name, Anschrift, E-Mail-Adresse]</mark></p>
<h2>Welche Daten die App speichert</h2>
<ul>
<li>Deine E-Mail-Adresse und dein Passwort. Das Passwort wird nur als Hash gespeichert und ist für niemanden lesbar.</li>
<li>Die Abos, die du einträgst: Name, Person (falls angegeben), Preis und Preisänderungen, Zahlungstermine, Kategorie, Bezahlart, Laufzeit, Kündigungsfrist und Notiz.</li>
<li>Beim Anmelden und beim Anfordern von Links einen Hashwert, der aus deiner IP-Adresse oder E-Mail-Adresse gebildet wird. Er begrenzt die Zahl der Versuche und wird nach etwa einem Tag gelöscht.</li>
</ul>
<h2>Cookies</h2>
<p>Die App setzt ein Cookie namens „abo“. Es hält dich angemeldet und schützt Formulare. Es gibt kein Tracking und keine Inhalte von fremden Servern.</p>
<h2>E-Mails</h2>
<p>Du bekommst E-Mails, um dein Konto zu bestätigen oder ein neues Passwort festzulegen, und Erinnerungen an Kündigungsfristen und Preiserhöhungen. Die Erinnerungen kannst du unter „Konto“ abschalten.</p>
<h2>Löschen</h2>
<p>Unter „Konto“ kannst du dein Konto mit allen Abos sofort löschen. Nicht bestätigte Konten werden nach etwa 7 Tagen gelöscht.</p>
<h2>Weitere Angaben</h2>
<p><mark>[Fehlt: Hosting-Anbieter und Server-Protokolle, Rechtsgrundlagen, Speicherdauer von Sicherungen, Betroffenenrechte, zuständige Aufsichtsbehörde]</mark></p>
</section>
<?php page_end();
