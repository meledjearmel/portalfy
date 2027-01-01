# Plan d'exécution — PortalFy

> Ce fichier est la source de vérité de l'avancement du projet, indépendante de
> toute session de conversation. Toute session (Claude Code ou autre) doit le
> lire avant de reprendre le travail, et le mettre à jour après chaque étape
> validée. La spec complète reste dans
> [docs/project-instruction.md](project-instruction.md) — ce fichier n'en est
> que le suivi d'exécution.

## Règle de fonctionnement (rappel permanent)

- **Une étape à la fois.** Ne pas enchaîner sur l'étape suivante sans
  validation explicite d'Armel, même si tout compile.
- Avant toute tâche : vérifier les Skills pertinents (`portalfy-design`,
  guidelines `laravel/boost`, `.claude/skills/*`) et les combiner si plusieurs
  s'appliquent — ne jamais travailler de mémoire seule.
- Respecter strictement le principe UX : achat sans compte obligatoire, jamais
  de champ "code d'accès" en élément central de l'accueil, jamais d'erreur
  technique brute affichée au client.
- Ne pas modifier les dépendances ni créer de nouveaux dossiers racine sans
  accord.
- Mettre à jour la case à cocher + la section "État courant" de ce fichier dès
  qu'une étape est terminée et validée.

## État courant

**Étapes 4 à 9 — terminées, étape 9 en attente de validation d'Armel avant
de passer à l'étape 10 (audit).** Le parcours principal est maintenant complet et
temps réel de bout en bout : achat → paiement GeniusPay (vraies clés
sandbox + vrai routeur RouterOS configurés en local par Armel, `.env` non
versionné) → webhook → `Order` marquée payée → facture générée si le
client est connecté → compte Hotspot provisionné sur RouterOS → code
affiché **instantanément** sur l'écran de retour paiement via Reverb
(`wire:poll` en filet de sécurité) → actions Copier/Partager. Un job de
réconciliation planifié rattrape les commandes dont le webhook GeniusPay
n'arriverait jamais.

Décision technique notable : le channel Reverb du suivi de commande est
**public**, pas privé (voir détail étape 7 ci-dessous) — un `PrivateChannel`
Reverb/Pusher exige un utilisateur authentifié avant même sa closure
d'autorisation, incompatible avec l'achat sans compte.

Revue `/code-review` (8 agents) sur les 3 derniers commits — corrigé :
- **Fond de page** : `WifiZoneSetting::background_url()` utilisait
  `Vite::asset()` sur une image jamais déclarée en entrée Vite ni référencée
  dans le CSS/JS → `ViteException` garantie sur chaque page publique dès le
  premier déploiement buildé (masqué en local par un fichier `public/hot`
  qui traînait). Image déplacée vers `public/images/`, accesseur basculé
  sur `asset()` (ne dépend plus du manifeste Vite).
- **Race condition facture** : `MarkOrderAsPaid` calculait
  `max('number')+1` sans verrou alors que la colonne est unique en BDD —
  deux webhooks concurrents pouvaient se marcher dessus. Protégé par
  `Cache::lock()`.
- **Code Hotspot insensible à la casse** : la recherche par code ne
  normalisait pas la casse alors que les codes sont générés en majuscules —
  un code valide tapé en minuscules était refusé à tort. Corrigé.
- **Commande "orpheline" jamais vraiment supprimée** : l'échec de connexion
  à GeniusPay ne faisait qu'un soft-delete sur l'`Order` (le modèle utilise
  `SoftDeletes`) au lieu de la purger réellement. `forceDelete()`.
- **Duplication `MarkOrderAsPaid`/`MarkOrderAsFailed`** : logique de
  recherche de commande factorisée dans un trait
  `App\Listeners\Concerns\FindsOrderByPaymentReference`.
- **Garde-fou `MarkOrderAsFailed`** durci : ne bascule qu'une commande
  encore `Pending` vers `Failed` (au lieu de "tout sauf déjà payée").
- **`Package::duration_label`** : edge case `duration_minutes = 0`
  affichait "0 mois" au lieu d'un texte cohérent.
- Point noté mais non corrigé (faible priorité, sera revisité à l'étape 6
  quand la vraie génération de code sera écrite) : `HotspotAccountFactory`
  génère des codes à 6 caractères sans retry sur collision.

Décisions produit prises avec Armel pendant ces étapes :
- **Statut "déjà utilisé"** ajouté à `HotspotAccountStatus` (`Used`), avec
  son propre message. La transition Active → Used sera posée au
  provisioning RouterOS (étape 6).
- **Récapitulatif** : la création de l'`Order` et l'appel au gateway sont
  bien allés ensemble (étape 5), pas de création anticipée avant que le
  paiement ne soit branché.
- **Direction visuelle "Liquid Glass"** : exception actée dans le skill
  `portalfy-design` à sa propre contrainte de performance par défaut — fond
  de page en image (configurable par l'admin via
  `WifiZoneSetting::background_path`/`background_url`, image par défaut du
  thème sinon), cartes/boutons/header en verre dépoli (distorsion SVG +
  `backdrop-filter: blur()`, classes `.glass-card`/`.glass-button`/`.glass-text`),
  couleur de la barre de progression `wire:navigate` alignée sur
  `WifiZoneSetting::color_primary`. Risque de performance sur mobile bas de
  gamme documenté et assumé.
- Fusion automatique des commandes anonymes par téléphone à l'inscription
  **retirée** de la spec (risque de récupération de l'historique d'un tiers
  via son seul numéro, sans vérification possible faute d'OTP SMS autorisé).
- Point identifié à l'étape 7 : le layout `/dashboard` partagé
  (`auth()->user()->name`) supposait le guard `web`, inutilisable tel quel
  par un `Customer`. Résolu en deux temps : étape 8, `config('fortify.home')`
  redirige les clients vers `/compte` (guard `customer`) plutôt que
  `/dashboard` ; étape 9, l'écran `/dashboard` placeholder du starter kit est
  retiré et remplacé par le vrai dashboard admin sous `/admin` (guard `web`).
- `store_transactions` désactivé côté package GeniusPay (table
  `geniuspay_transactions` redondante avec notre `Order`).
- Dépôt rendu public : https://github.com/meledjearmel/portalfy (vérifié
  avant publication : aucun secret commité, seul `.env.example` est suivi).

Commits : `b9c8a37` (initial, étapes 0-2), `695ce92` (correctifs revue),
`5a43b03` (thème étape 3), `94326d6` (écrans publics + glassmorphism,
étape 4), ... , `06dbc1c` (correctifs revue provisioning/réconciliation),
`579b344` (étape 8 — parcours compte client). Étape 9 pas encore commitée.

Pint, Larastan (5 erreurs préexistantes hors périmètre) et la suite de
tests (125 passed, 1 skipped 2FA, 1 risky préexistant) au vert.

---

## Étapes

### ✅ 0. Laravel Boost
- [x] `composer require laravel/boost --dev`
- [x] `php artisan boost:install` (présence de `boost.json`)

### ✅ 1. Migrations + modèles + guards
- [x] Migration + modèle `WifiZoneSetting` (config mono-ligne : identité,
      couleurs, contact, horaires, réseaux sociaux, CGU, `credential_mode`)
- [x] Migration + modèle `Package` (nom, prix TTC, durée, débit max, nb
      appareils, description courte, badge "Populaire", actif, ordre)
- [x] Migration + modèle `Order` (référence unique, package_id, customer_id
      nullable, téléphone, montant, état, fournisseur/référence paiement)
- [x] Migration + modèle `HotspotAccount` (order_id, code, statut d'accès
      distinct du statut de paiement, dates d'activation/expiration)
- [x] Migration + modèle `Customer` (email + mot de passe guard `customer`,
      téléphone, fusion des commandes anonymes par téléphone à la création,
      + `status` `CustomerStatus` Active/Suspended ajouté à la demande
      d'Armel en cours d'étape)
- [x] Migration + modèle `Invoice` (1-1 avec Order si customer_id existe,
      numéro séquentiel sans trou, PDF immuable, TTC uniquement)
- [x] Config des deux guards dans `config/auth.php` : `web` → `User` (déjà en
      place), `customer` → `Customer`
- [x] Adapter `config/fortify.php` pour appliquer Fortify uniquement au guard
      `customer` (ce n'est pas son comportement par défaut) — actions
      `CreateNewUser`/`ResetUserPassword` réécrites pour `Customer`
- [x] Factories + seeders pour chaque nouveau modèle
- [x] `SoftDeletes` sur les modèles métier concernés (`Package`, `Order`,
      `HotspotAccount`, `Customer`, `Invoice`, `User` — appliqué partout)

### ✅ 2. Structure applicative
- [x] `app/Actions` (logique métier partagée Livewire/API) — déjà en place
      depuis le scaffold Fortify (`app/Actions/Fortify/*`)
- [x] `app/Contracts` (dont `PaymentGatewayContract`) — interface
      `createPayment(Order): PaymentInitiation` / `getPaymentUrl(Order): string`,
      DTO `PaymentInitiation` associé ; aucune implémentation GeniusPay
      liée pour l'instant (étape 5)
- [x] `app/Listeners` — pas encore créé : aucun listener nécessaire tant que
      rien n'émet d'event (arrivera naturellement à partir de l'étape 5/6/7,
      `make:listener` créera le dossier au premier besoin réel)

### ✅ 3. Flux + thème
- [x] Installation Flux (tier gratuit) — déjà en place dès le scaffold
      initial (`livewire/flux`, `flux.css` importé)
- [x] Thème Tailwind turquoise (`#0F9D8C` accent, `#0B2B26` texte, blanc/gris
      très clair, Manrope, pas de dégradés/ombres lourdes) — voir Skill
      `portalfy-design`. Police Instrument Sans → Manrope
      (`vite.config.js` + `resources/css/app.css`), tokens `--color-accent`
      (turquoise), `--color-ink`, `--color-surface`,
      `--color-success/warning/danger` ajoutés dans `@theme`. Le radius
      "cartes 12px" sera appliqué directement sur les composants au fil de
      l'étape 4 (pas de composant carte générique à styliser pour l'instant)

### ✅ 4. Écrans publics — parcours principal
- [x] Accueil (achat dominant + "j'ai déjà un code" secondaire) — `pages::home`,
      route `home` (`/`)
- [x] Liste des forfaits — `pages::packages.index`, route `packages.index`
      (`/forfaits`). Accesseur `Package::duration_label` ajouté (texte lisible :
      "1 heure", "3 jours", "1 mois"...)
- [x] Récapitulatif avant paiement — `pages::orders.create`, route
      `orders.create` (`/forfaits/{package}/commande`). Le bouton "Payer" crée
      réellement l'`Order` (pending) et appelle `PaymentGatewayContract`
      (branché à l'étape 5)
- [x] Retour paiement ("Vérification de votre paiement...") — `pages::orders.return`,
      route `orders.return` (`/commandes/{order:reference}/retour`),
      `wire:poll` en attendant Reverb (étape 7)
- [x] Paiement réussi + affichage du code d'accès — même écran que le retour
      paiement : affiche le code si `hotspotAccount` existe, sinon "accès en
      cours d'activation" tant que le provisioning RouterOS (étape 6) n'existe
      pas
- [x] Connexion avec code existant + erreurs reformulées (invalide / expiré /
      déjà utilisé / suspendu) — `pages::hotspot-access.show`, route
      `hotspot-access.show` (`/j-ai-un-code`). `HotspotAccountStatus` complété
      avec `Used` sur demande d'Armel ; la transition Active → Used sera
      posée au provisioning RouterOS (étape 6)
- [x] Layout public créé (`layouts/public.blade.php`, mobile-first, sans sidebar
      admin) + `WifiZoneSetting::current()` injecté via View Composer
      (`AppServiceProvider`), jamais en dur dans les vues
- [x] Tests Feature (`tests/Feature/Public/*`) pour les 6 écrans livrés

### ✅ 5. Intégration GeniusPay
- [x] Config `geniuspay/laravel-geniuspay` publiée (`config/geniuspay.php`),
      `store_transactions` désactivé (table `geniuspay_transactions` du
      package redondante avec notre propre `Order`)
- [x] `PaymentGatewayContract` implémenté par `App\Services\GeniusPayGateway`
      (createPayment/getPaymentUrl au-dessus de la façade `GeniusPay`), bindé
      dans `AppServiceProvider`
- [x] Listeners sur les events du package (`App\Listeners\MarkOrderAsPaid` /
      `MarkOrderAsFailed`, découverts automatiquement par convention Laravel
      — pas d'enregistrement manuel) : marquent l'`Order`, génèrent l'`Invoice`
      si `customer_id` existe. Provisioning RouterOS et broadcast Reverb
      laissés en TODO explicite (étapes 6/7)
- [x] Tests bout-en-bout du webhook réel (signature HMAC valide/invalide,
      `tests/Feature/GeniusPayWebhookTest.php`), pas seulement des listeners
      isolés

### ✅ 6. Intégration RouterOS
- [x] Package installé : `zilleali/mikrotik-laravel` (déjà dans
      `composer.json`, remplace `evilfreelancer/routeros-api-php`)
- [x] `ProvisionHotspotAccountAction` (`app/Actions/`) : génère le code (6
      caractères), crée l'utilisateur Hotspot via `MikroTik::hotspot()->createUser()`
      (`limit-uptime` déduit de `Package::duration_minutes`, `rate-limit` de
      `max_speed_mbps`), puis le `HotspotAccount` local. Respecte
      `credential_mode` : `Unique` → code = login = mot de passe RouterOS ;
      `Separate` → `secret` distinct généré pour le mot de passe. N'importe
      jamais d'exception : un échec RouterOS (routeur injoignable) est loggé
      et laisse l'Order payée sans `HotspotAccount` (écran de retour paiement
      déjà prévu pour ce cas — "en cours d'activation"), à rattraper par un
      futur job de réconciliation (étape 7)
- [x] Branché dans `MarkOrderAsPaid` (injection par constructeur — Laravel
      n'injecte pas de dépendances supplémentaires dans la signature de
      `handle()` d'un Listener classique, contrairement aux Jobs)
- [x] Tests avec `MikrotikFake` du package (aucune connexion réseau réelle
      pendant les tests) : happy path `Unique`/`Separate`, échec RouterOS
      catché proprement, intégration bout-en-bout via le listener et le vrai
      webhook
- [x] **Retour au portail en fin de session** (validé le 2027-01-01) : quand
      le temps d'un client est écoulé, son téléphone restait connecté au wifi
      sans internet. Un script `on-logout` sur les profils Hotspot supprime
      son cookie et l'éjecte du wifi ; il se reconnecte et retrouve le portail
  - Script dans `config/hotspot.php` (`hotspot.on_logout_script`),
    surchargeable par `HOTSPOT_ON_LOGOUT_SCRIPT` (vide = désactivé)
  - Envoyé à la création d'un profil (`CreateHotspotAccountAction` et écran
    admin du routeur). Un profil `portalfy-XM` réutilisé est corrigé à la
    création d'un code si son script est absent ou différent
    (`UpdateHotspotProfileLogoutScriptAction`) ; un échec est journalisé, sans
    bloquer la vente
  - `php artisan hotspot:sync-profiles` l'applique à tous les profils du
    routeur (`--dry-run` pour simuler). Seul moyen de couvrir le profil
    utilisé par les forfaits sans limite de débit
  - Le package n'a pas de modification de profil : `/set` passe par
    `MikroTik::diagnostics()->getRaw()`
  - **Non vérifié en conditions réelles** : `on-logout` s'exécute à chaque
    fin de session, donc peut-être aussi après une mise en veille
    (`keepalive-timeout`/`idle-timeout`). Un client à qui il reste du temps
    devrait alors ressaisir son code. À tester sur le routeur avec la variable
    `$cause`, pour limiter si possible le script à la fin de crédit
  - Commande pas encore lancée sur le vrai routeur

### ✅ 7. Broadcasting Reverb
- [x] Channel **public** par commande (`orders.{reference}`), pas privé —
      décision technique : un `PrivateChannel` Reverb/Pusher exige un
      utilisateur authentifié *avant même* d'exécuter la closure
      d'autorisation personnalisée (`isGuardedChannel` + `retrieveUser` dans
      `PusherBroadcaster::auth()`), ce qui est incompatible avec le parcours
      anonyme (achat sans compte). La référence de commande (10 caractères
      aléatoires, ~3,6×10¹⁵ combinaisons) sert de secret : le nom du canal
      lui-même n'est jamais deviné par un tiers
- [x] Event `App\Events\HotspotAccountProvisioned` (`ShouldBroadcast`),
      diffusé par `ProvisionHotspotAccountAction` après création réussie du
      `HotspotAccount`. `broadcastWith()` n'expose jamais `secret`
- [x] `pages::orders.return` écoute l'event via `getListeners()`
      (`echo:orders.{reference},HotspotAccountProvisioned`) pour affichage
      instantané ; le `wire:poll` (5s) reste en filet de sécurité si Reverb
      est indisponible. Actions Copier (presse-papiers) et Partager (Web
      Share API, masqué si non supporté) ajoutées à l'écran
- [x] `App\Console\Commands\ReconcilePendingOrders`, planifiée toutes les 5
      minutes (`routes/console.php`) : rattrape les `Order` `pending` avec
      `payment_reference` depuis plus de 2 min via `GeniusPay::getPayment()`,
      réutilise les events du package (`PaymentCompleted`/`PaymentFailed`)
      pour ne pas dupliquer la logique déjà dans les Listeners existants.
      Filtrée sur `payment_provider = geniuspay` (n'interroge pas GeniusPay
      pour un futur autre gateway) et bornée à 24h d'âge max (un checkout
      abandonné n'est plus réinterrogé indéfiniment)
- [x] Tests : diffusion de l'event sans fuite du `secret`, réconciliation
      (payé/échoué/encore pending/trop récent/trop vieux/autre
      provider/erreur isolée par commande)

**Corrections `/code-review` post-étape 7 :**
- **Race condition sur le provisioning Hotspot** : un webhook GeniusPay
  redélivré (plus probable maintenant que le traitement bloque sur l'appel
  RouterOS) ou un chevauchement avec `ReconcilePendingOrders` pouvait
  déclencher deux provisionings RouterOS réels pour la même commande, le
  second échouant sur la contrainte unique `hotspot_accounts.order_id` avec
  une exception non catchée (voucher RouterOS orphelin, 500 côté webhook).
  Protégé par `Cache::lock()` scopé par commande dans `MarkOrderAsPaid`,
  avec re-vérification de `hotspotAccount` une fois le verrou acquis.
- **`ReconcilePendingOrders`** : une exception dans le traitement d'une
  commande (dispatch d'event → listener synchrone) interrompait toute la
  boucle, faisant sauter les commandes suivantes pour ce cycle. Chaque
  commande est maintenant isolée dans son propre try/catch.
- Commentaire de `resources/js/echo.js` corrigé (disait à tort
  "echo-private", risquant qu'un futur développeur "corrige" vers un canal
  privé et casse le parcours anonyme).

### ✅ 8. Parcours compte client
- [x] Fortify sur guard `customer` (inscription, connexion, mot de passe
      oublié) — écrans dédiés customer (`pages::auth.*`), repris dans le
      design glassmorphism, distincts de la page admin. `CreateNewUser`
      valide désormais le téléphone ivoirien (regex `01|05|07` + 10
      chiffres) en plus de l'email
- [x] `config('fortify.home')` corrigé : redirige vers `/compte`
      (`account.profile`), pas `/dashboard` (guard `web`/admin) — bug
      préexistant découvert en construisant l'étape
- [x] Profil (`/compte`), historique des achats (`/compte/achats`, statut
      Actif/Expiré/Activation en cours/En attente/Échoué/Remboursée calculé
      à partir de l'`Order` + son `HotspotAccount`)
- [x] Mes factures (`/compte/factures`) : téléchargement PDF à la demande
      via `barryvdh/laravel-dompdf` (installé avec l'accord d'Armel),
      généré au premier téléchargement puis mis en cache sur le disque
      `local` (privé), jamais envoyé par email. Autorisation stricte :
      403 si la facture n'appartient pas au client authentifié
- [x] Détail d'un accès actif (`/compte/acces/{hotspotAccount}`) — code,
      secret (mode `Separate`), expiration ; 403 si l'accès n'appartient pas
      au client authentifié
- [x] Tests Feature (`tests/Feature/Account/*`) : redirection des invités,
      isolation stricte entre clients (achats/factures/accès), calcul du
      statut d'achat, génération + téléchargement du PDF

**Corrections `/code-review` post-étape 8 :**
- **`ProvisionHotspotAccountAction`** : `HotspotAccount::create()` était en
  dehors du `try/catch` protégeant l'appel RouterOS, laissant une
  `QueryException` (collision improbable sur `code`) remonter non catchée
  après que le compte RouterOS ait déjà été créé côté routeur. Les deux
  étapes sont maintenant dans le même bloc, capturé en `\Throwable` (une
  `ValidationException` MikroTik étend `InvalidArgumentException`, pas
  `RuntimeException`, et passait au travers du catch précédent).
- Point signalé mais écarté après vérification : un mismatch supposé entre
  le nom d'event envoyé par Reverb (`App\Events\HotspotAccountProvisioned`)
  et celui attendu par le formateur par défaut de laravel-echo. En traçant
  le code du package (`EventFormatter.format()`), le préfixe de namespace
  par défaut `App.Events` est reconverti en backslashes avant comparaison
  — les deux chaînes correspondent bien. Faux positif de l'agent de revue.

### ✅ 9. Dashboard et écrans admin (`/admin`, guard `web`)
- [x] Page de connexion admin dédiée (Livewire maison,
      `Auth::guard('web')->attempt()`, throttle par email+IP) — `/admin/login`
      (`pages::admin.auth.login`, layout `layouts.auth` — sobre, sans le
      glassmorphism du portail public), séparée de la page de connexion
      customer. `bootstrap/app.php` : `redirectGuestsTo()` aiguille les
      invités vers `admin.login` ou `login` selon que la route visitée
      commence par `/admin` — sans ça, un admin non connecté atterrissait sur
      la page de connexion **client**
- [x] Middlewares admin explicitement scopés `auth:web` (pas juste `auth`) —
      `actingAs($customer, 'customer')` change aussi le guard *par défaut*
      pendant un test (`shouldUse()`), ce qui aurait rendu un `auth` non
      scopé perméable à un client authentifié. Même correction appliquée à
      `routes/settings.php` (même défaut fragile, découvert en même temps)
- [x] Dashboard (`/admin/tableau-de-bord`) : CA et nombre de ventes (`Order`
      payées), comptes Hotspot actifs, 10 dernières commandes avec statut.
      Temps réel via `App\Events\AdminDashboardActivity` (canal **privé**
      `admin.dashboard` — contrairement au parcours client anonyme, l'admin a
      une vraie session `web`, un `PrivateChannel` fonctionne normalement ici)
      dispatché par `MarkOrderAsPaid`/`MarkOrderAsFailed`, écouté via
      `echo-private:admin.dashboard,AdminDashboardActivity` → `$refresh`
- [x] Commandes (`/admin/commandes`) : liste paginée filtrable par statut
      (`#[Url]`)
- [x] Comptes Hotspot (`/admin/comptes-hotspot`) : liste paginée + actions
      Suspendre/Réactiver/Prolonger (la prolongation repart de `expires_at`
      s'il est encore futur, sinon de maintenant, en ajoutant la durée du
      forfait d'origine)
- [x] Forfaits (`/admin/forfaits`) : CRUD complet (modal Flux), soft delete
- [x] Clients (`/admin/clients`) : liste paginée + recherche email/téléphone
- [x] Corbeille (`/admin/corbeille`) : sélecteur de modèle (Forfaits,
      Commandes, Comptes Hotspot, Clients, Factures, Comptes admin) +
      restauration, tous les modèles soft-deleted du projet couverts
- [x] Paramètres (`/admin/parametres`) : édition complète de
      `WifiZoneSetting` (identité, upload logo/fond de page, couleurs,
      contact, `credential_mode`, textes légaux)
- [x] Comptes admin créés via artisan/tinker uniquement — aucune route
      d'auto-inscription `web` n'existe (Fortify ne sert que le guard
      `customer`)

**Bugs préexistants découverts et corrigés en construisant l'étape 9 :**
- `WifiZoneSetting::current()` : `firstOrCreate(['id' => 1])` ne recharge pas
  les valeurs par défaut posées par la migration (name, couleurs,
  `credential_mode`...) après création — l'instance en mémoire les avait à
  `null` juste après le tout premier appel (jamais remarqué jusqu'ici car un
  seeder ou un test antérieur créait toujours la ligne en premier). Corrigé
  par un rechargement (`fresh()`) quand `wasRecentlyCreated` est vrai.
- `WifiZoneSetting::background_url()` appelait `Storage::url()` sans préciser
  de disque : le disque par défaut de l'app est `local` (privé,
  `storage/app/private`), pas `public` — une image uploadée via le futur
  formulaire Paramètres aurait produit une URL 404. Corrigé
  (`Storage::disk('public')->url(...)`), `logo_url` ajouté avec la même
  logique. `php artisan storage:link` exécuté (jamais fait jusqu'ici).
- `config('fortify.home')` et le layout admin (`auth()->user()->name`)
  pointaient tous les deux vers `/dashboard`, un écran placeholder du
  starter kit jamais adapté — remplacé par le vrai dashboard admin sous
  `/admin`. La route/vue `dashboard` placeholder est retirée.

**Corrections `/code-review` (4 agents) post-étape 9 :**
- **Redirection invité par préfixe d'URL, pas par guard réel** :
  `bootstrap/app.php` n'aiguillait vers `admin.login` que pour les URLs
  `/admin/*` ; or `/settings/*` (paramètres du compte admin) est protégé par
  `auth:web` sans être sous `/admin` — un invité y était renvoyé vers la page
  de connexion **client**, qui ne peut jamais satisfaire `auth:web` (boucle
  de redirection). Corrigé en inspectant le middleware `auth:*` réellement
  posé sur la route courante plutôt qu'un préfixe d'URL.
- **Duplication de la correspondance statut → libellé/couleur** :
  `OrderStatus` (dashboard + commandes, avec un ordre déjà divergent entre
  les deux copies), `HotspotAccountStatus` et `CustomerStatus` dérivaient
  chacun leur `match` inline dans les vues. Centralisé en méthodes
  `label()`/`color()` sur les trois enums.
- **Reset redondant** dans `Forfaits::create()` : 4 propriétés étaient
  réassignées à la main à une valeur identique à leur défaut déclaré, alors
  que `reset([...])` les couvre nativement.
- **Landmine sur code mort** : `layouts/app/header.blade.php` (jamais câblé
  comme layout) et `welcome.blade.php` (jamais routé) référençaient encore
  `route('dashboard')`, supprimée par cette étape — corrigés vers
  `admin.dashboard` pour éviter un crash si l'un de ces fichiers était un
  jour réactivé.
- Point vérifié puis écarté : le canal privé `admin.dashboard` (`routes/channels.php`)
  a une closure d'autorisation `fn () => true` sans paramètre `$user` — en
  apparence permissif, mais `PusherBroadcaster::auth()` (utilisé aussi par
  le driver `reverb`) rejette déjà toute requête sur un canal `private-*`
  dont `retrieveUser()` est `null`, avant même d'appeler cette closure ; un
  visiteur anonyme n'y accède jamais. Commentaire clarifié pour éviter qu'un
  futur reviewer ne re-signale ce faux positif.

**Correctif post-étape 9 (2026-09-12, hors `/code-review`) : intégration RouterOS
manquante sur les actions admin Suspendre/Réactiver/Prolonger**
  ([⚡index.blade.php](../resources/views/pages/admin/hotspot-accounts/⚡index.blade.php)) —
  les trois actions ne touchaient que `hotspot_accounts.status`/`expires_at`
  en local, sans jamais appeler RouterOS : un compte "Suspendu" restait
  utilisable sur le vrai réseau, et "Prolonger" ne changeait rien au
  `limit-uptime` réellement posé sur le routeur (le compte se faisait couper
  à l'échéance d'origine malgré la prolongation affichée en BDD). Aucun test
  ne le couvrait (les tests n'asseraient que l'état BDD).
  - **Suspendre** : `MikroTik::hotspot()->disableUser($code)`, puis
    `kickHost($code)` pour couper une session déjà active
    (`ResourceNotFoundException` — pas de session en cours — absorbée
    silencieusement, ce n'est pas un échec).
  - **Réactiver** : `MikroTik::hotspot()->enableUser($code)`.
  - **Prolonger** : `MikroTik::hotspot()->updateUser($code, ['limit-uptime' =>
    ...])`, recalculé comme la durée totale entre `activated_at` et la
    nouvelle `expires_at` — cohérent avec le calcul initial du provisioning
    (`ProvisionHotspotAccountAction`).
  - Si l'appel RouterOS (désactivation/activation/mise à jour) échoue, l'état
    local n'est **pas** modifié et un toast d'erreur est affiché — jamais de
    statut local qui prétendrait un effet réel sur le routeur alors qu'il n'a
    pas eu lieu. Seul l'échec de `kickHost` (déconnexion immédiate) ne bloque
    pas la suspension, puisque désactiver le compte suffit à empêcher toute
    reconnexion.
  - Tests étendus (`tests/Feature/Admin/HotspotAccountsIndexTest.php`) :
    succès RouterOS pour les 3 actions (via `MikrotikFake`), échec RouterOS
    bloquant la mise à jour locale pour les 3 actions, session active
    absente lors d'une suspension, compte absent côté routeur, échec de
    `kickHost` isolé du reste de la suspension.
  - Point non traité (hors demande, à revisiter si besoin) : rien ne fait
    passer un `HotspotAccount` en statut `Expired` automatiquement à
    l'échéance — l'expiration réelle dépend uniquement du `limit-uptime`
    RouterOS ; le statut local `Expired` n'est jamais posé par un job.

**Intégration du portail captif RouterOS (login.html) — capture de contexte,
reformulation d'erreur, auto-connexion (2026-09-12, hors étapes numérotées)**

Le `login.html` du hotspot MikroTik redirige les clients non authentifiés vers
`/` (l'accueil, pas un endpoint dédié) avec `mac`/`ip`/`link-login`/
`link-orig`/`error` en query string quand la redirection vient du portail
captif. Trois volets implémentés :

- **Capture du contexte** (`App\Actions\CaptureHotspotContextAction`, branché
  sur `mount()` de [⚡home.blade.php](../resources/views/pages/⚡home.blade.php),
  seule route concernée) : valide `mac` (format), `ip` (IPv4) et surtout
  `link-login` — doit être une URL http(s) dont l'hôte est une IP **privée**,
  jamais un domaine ou une IP publique, sinon un lien forgé pourrait faire
  poster le code d'accès vers un serveur tiers. Stocké en session
  (`hotspot.context`) pour survivre à toute la navigation (forfait → paiement
  → retour → code). N'écrase jamais un contexte déjà valide si une navigation
  interne n'a plus ces paramètres ; une tentative invalide est loggée en
  warning.
- **Reformulation de `error`** (`App\Actions\MapHotspotLoginErrorAction`) :
  mappe les messages RouterOS officiels (fichier hotspot `errors.txt` :
  `uptime-limit`/`traffic-limit` → "Ce code a expiré.", `user-session-limit`
  → "Ce code a déjà été utilisé.", `invalid-username`/`wrong-mac-username`/
  `invalid-mac` → "Ce code n'est pas valide.", `auth-in-progress` → message de
  patience, tout le reste → message générique) — jamais le texte RouterOS
  brut. Affiché en bandeau sur l'accueil, jamais stocké en session
  (transitoire). RouterOS ne distingue volontairement pas "compte
  désactivé/suspendu" de "mauvais code" (même message générique
  `invalid username or password`, pour ne pas révéler l'existence d'un
  compte) : impossible donc d'afficher un message "suspendu" spécifique
  déclenché par RouterOS.
- **Auto-connexion** (composant `<x-hotspot-login-actions>`, partagé par le
  retour de paiement, "J'ai déjà un code" et le détail d'un accès) : si un
  contexte hotspot valide est en session, la page entière est redirigée en GET
  vers `link-login`, avec username/password résolus par
  `App\Actions\ResolveHotspotLoginCredentialsAction` selon `credential_mode`.
  Le profil du serveur hotspot doit autoriser `http-pap` (`login-by`). Un
  bouton "Se connecter au WiFi" permet de relancer la redirection à la main.
  Le bloc est en `wire:ignore` pour ne jamais être relancé par un
  `wire:poll`/événement Reverb. Sans contexte hotspot (visiteur arrivé hors
  wifi), aucune tentative : un message invite à rejoindre le wifi.
  - Remplace le formulaire caché posté dans un `<iframe>` : le portail est en
    https et `link-login` en http, les navigateurs bloquaient cette
    soumission (contenu mixte). Une navigation de premier niveau passe.
  - **"J'ai déjà un code"** : le visiteur vient de saisir son code, l'écran ne
    le réaffiche plus et ne propose ni "Copier" ni "Partager". Il voit
    "Connexion en cours...", ou "Code valide, mais pas encore connecté" hors
    wifi. Après connexion, RouterOS le renvoie (paramètre `dst`) sur
    `/connecte` (`pages::hotspot-access.connected`, "Vous êtes connecté !").
    Un refus du routeur ramène à l'accueil avec le message d'erreur reformulé.
  - **Contenu mixte** : `trustProxies` déclare les reverse proxies
    (`bootstrap/app.php`) et https est forcé si `APP_URL` est en https
    (`AppServiceProvider`), sinon l'appel Livewire partait en http.
  - **À vérifier sur le vrai routeur** : l'arrivée sur `/connecte`, qui suppose
    que `alogin.html` redirige vers `dst` (comportement standard MikroTik).
  - Tests : `tests/Feature/Public/HotspotContextCaptureTest.php`,
    `tests/Feature/Public/HotspotLoginErrorBannerTest.php`,
    `tests/Feature/Actions/MapHotspotLoginErrorActionTest.php`,
    `tests/Feature/Public/HotspotAutoLoginTest.php`,
    `tests/Feature/Public/HotspotAccessTest.php`,
    `tests/Feature/Public/HttpsBehindProxyTest.php`.

### ⬜ 10. Audit
- [ ] `LogsActivity` + `logOnlyDirty()` sur tous les modèles
- [ ] Logs manuels pour actions non-Eloquent (provisioning RouterOS, réception
      webhook, actions admin)
- [ ] Résolution correcte du causer (`User` ou `Customer`) selon le guard actif
- [ ] Chaque action tracée avec : causer, sujet, type d'action, date/heure,
      valeurs avant/après — suffisant pour retracer intégralement le parcours
      d'une personne (admin ou customer)
- [ ] Page Livewire+Flux maison pour parcourir/filtrer les logs (par causer,
      par sujet, par date) (`spatie/activitylog`, pas de plugin Filament)
- [ ] Suppressions (soft delete) et restaurations tracées dans ces logs

### ⬜ 11. Squelette API Sanctum
- [ ] Sanctum sur `Customer` (routes/contrôleurs client)
- [ ] Sanctum sur `User` (routes/contrôleurs admin)
- [ ] Deux ensembles de routes/contrôleurs distincts

---

## Écrans annexes (à ne pas oublier, hors parcours principal)

Public : création de compte, connexion compte, mot de passe oublié, aide/
contact, CGU, politique de confidentialité.

## Rappels transverses (valables à toutes les étapes)
- Jamais de notification SMS/email au client (temps réel uniquement)
- Logique métier dans Actions/Services, jamais dans les composants/contrôleurs
- Pas de multi-tenant réel, mais identité de zone toujours via
  `WifiZoneSetting`, jamais en dur
- **Pages de login admin et customer strictement séparées** (routes et
  composants distincts, un guard chacune) — jamais un écran de connexion
  partagé entre `web` et `customer`
- **Convention seeders/helpers (calquée sur le projet `registra`)** :
  - `app/helpers.php` (enregistré dans `composer.json` → `autoload.files`)
    contient les helpers dev de type `dev_admin_mail()`, `dev_customer_mail()`,
    `dev_password()` — gardés par `function_exists`, actifs uniquement en
    environnement `local`/`testing` (retournent `''` sinon). Déjà en place.
  - **Chaque nouvelle migration/modèle métier doit s'accompagner d'un Seeder
    dev correspondant** (`database/seeders/XxxSeeder.php`), utilisant si
    pertinent les helpers ci-dessus pour les identifiants (admin, customer de
    démo, etc.).
  - Ces seeders sont enregistrés dans `DatabaseSeeder::run()`, appelés
    uniquement `if (app()->environment('local'))` — jamais en production.
