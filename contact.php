<?php
/* ==========================================================================
   Formulaire de contact / réservation — La Skola
   Toute la validation est faite ICI, côté serveur : un robot n'exécute pas
   les contrôles du navigateur, il envoie directement ses données à ce fichier.
   ========================================================================== */

// ---------- Réglages ----------
const DESTINATAIRES   = "neodastes@gmail.com, info@laskola.be";
const EXPEDITEUR      = "no-reply@laskola.be";
const DELAI_MIN_SEC   = 3;        // un humain met plus de 3 s à remplir le formulaire
const DELAI_MAX_SEC   = 86400;    // page ouverte depuis plus de 24 h : on redemande
const ENVOIS_MAX      = 3;        // envois acceptés par adresse IP…
const FENETRE_SEC     = 600;      // …sur 10 minutes
const HEURE_OUVERTURE = "10:00";
const HEURE_FERMETURE = "23:00";
const SUJETS = [
    "reservation" => "Réservation de table",
    "evenement"   => "Événement privé / Projet",
    "autre"       => "Autre question",
];

// Adresses jetables les plus utilisées par les spammeurs
const DOMAINES_JETABLES = [
    "yopmail.com", "yopmail.fr", "yopmail.net", "mailinator.com", "guerrillamail.com", "guerrillamail.net",
    "guerrillamail.org", "sharklasers.com", "grr.la", "10minutemail.com", "10minutemail.net", "temp-mail.org",
    "tempmail.com", "tempmail.net", "tempmailo.com", "temp-mail.io", "throwawaymail.com", "trashmail.com",
    "trashmail.de", "getnada.com", "nada.email", "maildrop.cc", "dispostable.com", "fakeinbox.com",
    "mintemail.com", "mohmal.com", "mailnesia.com", "mytemp.email", "emailondeck.com", "spamgourmet.com",
    "jetable.org", "moakt.com", "tempr.email", "discard.email", "mailcatch.com", "burnermail.io",
    "tmpmail.org", "tmpmail.net", "inboxkitten.com", "luxusmail.org", "emailfake.com", "crazymailing.com",
    "armyspy.com", "cuvox.de", "dayrep.com", "einrot.com", "fleckens.hu", "gustr.com", "jourrapide.com",
    "rhyta.com", "superrito.com", "teleworm.us", "spambox.us", "byom.de", "trbvm.com", "mail-temp.com",
];

// Formulations typiques des messages de spam et d'arnaque (mots entiers)
const MOTS_SPAM = [
    "viagra", "cialis", "casino", "poker", "bitcoin", "btc", "crypto", "cryptocurrency", "ethereum", "forex",
    "binary options", "investment opportunity", "loan", "payday", "backlink", "backlinks", "seo",
    "search engine", "guest post", "web design services", "rank your website", "increase traffic",
    "increase your sales", "google first page", "porn", "xxx", "escort", "dating", "hookup", "sex",
    "inheritance", "beneficiary", "wire transfer", "western union", "moneygram", "lottery", "you have won",
    "gift card", "telegram", "whatsapp me", "click here", "unsubscribe",
];

// ---------- Petits outils ----------
function longueur(string $s): int
{
    return function_exists("mb_strlen") ? mb_strlen($s, "UTF-8") : (int)preg_match_all('/./us', $s);
}

function champ(string $nom): string
{
    $v = $_POST[$nom] ?? "";
    return is_string($v) ? trim($v) : "";
}

// Supprime les retours à la ligne : empêche d'injecter des en-têtes dans l'e-mail
function sans_retour_ligne(string $s): string
{
    return str_replace(["\r", "\n"], "", $s);
}

function page(int $code, string $titre, array $lignes): void
{
    http_response_code($code);
    header("Content-Type: text/html; charset=UTF-8");
    $t = htmlspecialchars($titre, ENT_QUOTES, "UTF-8");
    $li = "";
    foreach ($lignes as $l) {
        $li .= "<li>" . htmlspecialchars($l, ENT_QUOTES, "UTF-8") . "</li>";
    }
    echo '<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex"><title>' . $t . ' — La Skola</title>
<link rel="icon" href="favicon.ico" sizes="any">
<style>
 body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#1a1a18;color:#F2EDE3;
      font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;padding:1.5rem;box-sizing:border-box}
 .box{max-width:560px;width:100%;padding:2.2rem 1.8rem;border:1px solid rgba(201,169,110,.35);border-radius:10px;background:rgba(0,0,0,.35)}
 h1{font-family:"Cormorant Garamond",Georgia,serif;font-weight:500;color:#E2D1A8;margin:0 0 1rem;font-size:1.9rem}
 ul{margin:0 0 1.8rem;padding-left:1.2rem;line-height:1.6;color:#D8D0C2}
 a{display:inline-block;padding:.85rem 1.8rem;border-radius:50px;background:#C9A96E;color:#14140F;text-decoration:none;
   font-weight:700;letter-spacing:.12em;text-transform:uppercase;font-size:.78rem}
</style></head><body><div class="box"><h1>' . $t . '</h1><ul>' . $li . '</ul>
<a href="index.html#contact" onclick="if(history.length>1){history.back();return false;}">&larr; Corriger ma demande</a>
</div></body></html>';
    exit;
}

// Robot détecté : on fait comme si tout s'était bien passé, pour qu'il ne s'adapte pas.
function refus_silencieux(): void
{
    header("Location: merci.html", true, 303);
    exit;
}

// ---------- Uniquement des envois de formulaire ----------
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    header("Location: index.html");
    exit;
}

// ---------- 1. Pièges à robots ----------
// Champ invisible : un humain ne le voit pas, un robot le remplit.
if (champ("site_web") !== "") {
    refus_silencieux();
}

// Délai de remplissage : l'heure d'ouverture de la page est posée par le navigateur.
$debut  = champ("t");
$ecoule = ctype_digit($debut) ? time() - intdiv((int)$debut, 1000) : -1;
if ($ecoule < 0) {
    page(400, "Envoi impossible", ["Votre navigateur n'a pas pu valider le formulaire. Rechargez la page et réessayez, ou appelez-nous au 010 22 78 68."]);
}
if ($ecoule < DELAI_MIN_SEC) {
    refus_silencieux();
}
if ($ecoule > DELAI_MAX_SEC) {
    page(400, "Formulaire expiré", ["La page est ouverte depuis trop longtemps. Rechargez-la puis renvoyez votre demande."]);
}

// ---------- 2. Récupération ----------
$prenom    = champ("prenom");
$nom       = champ("nom");
$email     = champ("email");
$telephone = champ("telephone");
$sujet     = champ("sujet");
$convives  = champ("convives");
$date      = champ("date");
$heure     = champ("heure");
$message   = champ("message");

$erreurs = [];

// ---------- 3. Prénom et nom : lettres (accents compris), espaces, tirets, apostrophes ----------
$lettres = "/^\p{Latin}[\p{Latin}' \-]{0,48}\p{Latin}$/u";
foreach (["prénom" => $prenom, "nom" => $nom] as $libelle => $v) {
    if ($v === "") {
        $erreurs[] = "Le $libelle est obligatoire.";
    } elseif (!preg_match($lettres, $v)) {
        $erreurs[] = "Le $libelle ne doit contenir que des lettres (2 à 50 caractères).";
    }
}

// ---------- 4. E-mail : format, pas d'adresse jetable, domaine qui reçoit vraiment du courrier ----------
if ($email === "" || longueur($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erreurs[] = "L'adresse e-mail n'est pas valide.";
} else {
    $domaine = strtolower(substr(strrchr($email, "@"), 1));
    if (in_array($domaine, DOMAINES_JETABLES, true)) {
        $erreurs[] = "Les adresses e-mail temporaires ne sont pas acceptées. Merci d'utiliser votre adresse habituelle.";
    } elseif (!checkdnsrr($domaine, "MX") && !checkdnsrr($domaine, "A")) {
        $erreurs[] = "Le domaine « $domaine » ne reçoit pas d'e-mails. Vérifiez l'orthographe de votre adresse.";
    }
}

// ---------- 5. Téléphone ----------
$tel = preg_replace('/[\s.\/()\-]/', "", $telephone);
$tel_ok = preg_match('/^(\+|00)32[1-9]\d{7,8}$/', $tel)    // Belgique, format international
       || preg_match('/^0[1-9]\d{7,8}$/', $tel)             // Belgique / France, format national
       || preg_match('/^(\+|00)[1-9]\d{7,13}$/', $tel);     // autre pays (norme E.164)
$partie_locale = preg_replace('/^(\+|00)\d{2}|^0/', "", $tel);
if ($tel_ok && (preg_match('/^(\d)\1+$/', $partie_locale)                    // 000000000
               || strpos("01234567890123", $partie_locale) !== false        // 123456789
               || strpos("98765432109876", $partie_locale) !== false)) {    // 987654321
    $tel_ok = false;
}
if (!$tel_ok) {
    $erreurs[] = "Le numéro de téléphone n'est pas valide (exemples : 0477 12 34 56 ou +32 477 12 34 56).";
}

// ---------- 6. Sujet, convives, date, heure ----------
if (!array_key_exists($sujet, SUJETS)) {
    $erreurs[] = "Merci de choisir le sujet de votre demande.";
}
if ($convives !== "" && (!ctype_digit($convives) || (int)$convives < 1 || (int)$convives > 100)) {
    $erreurs[] = "Le nombre de convives doit être compris entre 1 et 100.";
}
if ($date !== "") {
    $bxl = new DateTimeZone("Europe/Brussels");
    $d   = DateTime::createFromFormat("!Y-m-d", $date, $bxl);
    $auj = new DateTime("today", $bxl);
    if (!$d || $d->format("Y-m-d") !== $date) {
        $erreurs[] = "La date n'est pas valide.";
    } elseif ($d < $auj) {
        $erreurs[] = "La date choisie est déjà passée.";
    } elseif ($d > (clone $auj)->modify("+1 year")) {
        $erreurs[] = "Les réservations sont possibles jusqu'à un an à l'avance.";
    }
}
if ($heure !== "") {
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) {
        $erreurs[] = "L'heure n'est pas valide.";
    } elseif ($heure < HEURE_OUVERTURE || $heure > HEURE_FERMETURE) {
        $erreurs[] = "Nous sommes ouverts de 10h à 23h.";
    }
}

// ---------- 7. Message : longueur, liens, contenu publicitaire ----------
$n = longueur($message);
if ($n < 10) {
    $erreurs[] = "Votre message est trop court (10 caractères minimum).";
} elseif ($n > 2000) {
    $erreurs[] = "Votre message est trop long (2000 caractères maximum).";
}

$tout = "$prenom $nom $message";
$spam = preg_match('~(https?://|www\.|\[url|<a\s|\.(ru|cn|xyz|top|click|link|online|site|shop)\b)~i', $message)
     || preg_match('/[\p{Cyrillic}\p{Han}\p{Hangul}\p{Thai}]/u', $tout);
if (!$spam) {
    $bas = strtolower($tout);
    foreach (MOTS_SPAM as $mot) {
        if (preg_match('/\b' . preg_quote($mot, "/") . '\b/u', $bas)) {
            $spam = true;
            break;
        }
    }
}
if ($spam) {
    $erreurs[] = "Votre message a été identifié comme indésirable (liens ou contenu publicitaire). S'il s'agit d'une erreur, appelez-nous au 010 22 78 68.";
}

if ($erreurs) {
    page(422, "Quelques corrections à faire", $erreurs);
}

// ---------- 8. Limite d'envois par adresse IP ----------
$dossier = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "laskola_contact";
if (!is_dir($dossier)) {
    @mkdir($dossier, 0700, true);
}
$fichier = $dossier . DIRECTORY_SEPARATOR . hash("sha256", $_SERVER["REMOTE_ADDR"] ?? "inconnue") . ".json";
$envois  = is_file($fichier) ? (json_decode((string)@file_get_contents($fichier), true) ?: []) : [];
$envois  = array_values(array_filter($envois, fn($t) => $t > time() - FENETRE_SEC));
if (count($envois) >= ENVOIS_MAX) {
    page(429, "Trop de demandes", ["Vous avez déjà envoyé plusieurs demandes. Merci de patienter quelques minutes, ou appelez-nous au 010 22 78 68."]);
}

// ---------- 9. Préparation de l'e-mail ----------
$h         = fn($s) => htmlspecialchars($s, ENT_QUOTES, "UTF-8");
$sujet_lib = SUJETS[$sujet];
$email     = sans_retour_ligne($email);

// Sujet encodé en UTF-8 : les accents des prénoms s'affichent correctement dans la boîte mail
$subject_email = "=?UTF-8?B?" . base64_encode(sans_retour_ligne("Nouvelle demande ($sujet_lib) - $prenom $nom")) . "?=";

$email_content = "
    <html>
    <head>
      <title>Nouvelle demande - La Skola</title>
      <style>
        body { font-family: 'Helvetica Neue', Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; background: #fff; border: 1px solid #d4af37; border-radius: 5px; }
        h2 { color: #d4af37; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { padding: 12px; border-bottom: 1px solid #eee; text-align: left; }
        th { width: 35%; color: #222; font-weight: bold; }
        .message-box { background: #fafafa; padding: 15px; border: 1px solid #eee; border-left: 4px solid #d4af37; margin-top: 20px; font-style: italic; }
        .footer { text-align: center; margin-top: 30px; font-size: 0.9em; color: #777; }
      </style>
    </head>
    <body>
      <div class='container'>
        <h2>🍽️ Nouvelle demande - Brasserie La Skola 🍷</h2>
        <p>Vous avez reçu une nouvelle demande via le formulaire du site web.</p>

        <table>
          <tr><th>Sujet :</th><td><strong>{$h($sujet_lib)}</strong></td></tr>
          <tr><th>Nom :</th><td>{$h($prenom)} {$h($nom)}</td></tr>
          <tr><th>E-mail :</th><td><a href='mailto:{$h($email)}'>{$h($email)}</a></td></tr>
          <tr><th>Téléphone :</th><td>{$h($telephone)}</td></tr>
          <tr><th>Date & Heure :</th><td>{$h($date)} à {$h($heure)}</td></tr>
          <tr><th>Convives :</th><td>{$h($convives)}</td></tr>
        </table>

        <p><strong>Message :</strong></p>
        <div class='message-box'>
          " . nl2br($h($message)) . "
        </div>

        <div class='footer'>
          <p>Ce message a été envoyé depuis le site web de la Brasserie La Skola.</p>
        </div>
      </div>
    </body>
    </html>
    ";

$headers  = "MIME-Version: 1.0\r\n";
$headers .= "Content-type:text/html;charset=UTF-8\r\n";
// L'expéditeur doit être sur le domaine de l'hébergement (OVH), sinon le mail part en spam
$headers .= "From: Brasserie La Skola <" . EXPEDITEUR . ">\r\n";
// « Répondre » écrit directement au client
$headers .= "Reply-To: {$email}\r\n";

// ---------- 10. Envoi (le 5e paramètre -f force l'expéditeur d'enveloppe sur OVH) ----------
if (mail(DESTINATAIRES, $subject_email, $email_content, $headers, "-f " . EXPEDITEUR)) {
    $envois[] = time();
    @file_put_contents($fichier, json_encode($envois), LOCK_EX);
    header("Location: merci.html", true, 303);
    exit;
}
page(500, "Envoi impossible", ["Une erreur est survenue lors de l'envoi de votre message. Réessayez plus tard, ou appelez-nous au 010 22 78 68."]);
