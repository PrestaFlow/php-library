# Modules natifs — Lot 3 : Avis produits et Contact (PS9)

## Contexte

Suite du chantier « suites démo sur les modules natifs » (voir `2026-11-30-native-modules-lot1-design.md` et `…-lot2-design.md`). Chaque suite sert à la fois de **démo**, d'**exemple à copier** et de **test de non-régression** : une configuration faite en BO, vérifiée par son effet en FO.

Ce lot couvre :

- **Avis produits** (`productcomments`, 7.0.0 sur la boutique locale)
- **Contact** (`contactform`)

On développe en v9 d'abord. La parité v8/v7 viendra plus tard. Le lot 4 (contenu de la home) tourne en parallèle sur la même boutique : ce lot ne touche jamais à la configuration des modules de la home.

On réutilise :

- `BackOffice\Modules\Page` (état du module, lien « Configurer » qui porte le jeton) et le scénario `EnsureModule` ;
- `EnsureTestAccount` (client de test, mot de passe propre à la suite) ;
- la page `FrontOffice\Contact` (`sendMessage`, `hasSentConfirmation`), la page `BackOffice\CustomerService` (`hasThreadFrom`) et le scénario `ContactForm` ;
- le modèle des suites `WishlistTest` / `NewsletterTest` / `SearchTest` (groupes `modules` / `demo` / `<module>`, rejouables, locale du run, aucun thème codé en dur).

## Constats qui orientent le design

- **`productcomments` a une page de configuration HelperForm** (`submitModerate`) avec `PRODUCT_COMMENTS_MODERATE` (actif par défaut). Quand la modération est active, la page liste les « Avis en attente de validation » avec des liens Approuver / Supprimer porteurs du jeton. Le lien Supprimer passe par un `confirm()` JS : on suit son `href` plutôt que de cliquer.
- **Les invités ne peuvent pas poster** par défaut (`PRODUCT_COMMENTS_ALLOW_GUESTS = 0`) : un client connecté poste l'avis.
- **Délai minimal entre deux avis** d'un même client sur un même produit : `PRODUCT_COMMENTS_MINIMAL_TIME = 30` s. Deux runs rapprochés peuvent donc se voir refuser l'envoi (« You are not allowed to post a review at the moment… »).
- **Le formulaire d'avis est une modale AJAX** sur la fiche produit ; la liste des avis est chargée en AJAX. La modale de confirmation diffère selon que l'avis est modéré ou non.
- **`contactform` n'a pas de réglage à effet visible en FO** (e-mail de confirmation, réception par e-mail). Le réglage BO qui change le formulaire FO, ce sont les **contacts** (Paramètres de la boutique > Contact > Contacts, grille Symfony en PS9) : chaque contact devient un sujet du formulaire, et un contact avec « Enregistrer les messages » crée un fil dans le Service client.

## Approche retenue

Une suite par module, comme aux lots 1 et 2. Aucun nouveau scénario : `EnsureModule` et `EnsureTestAccount` suffisent comme fixtures.

Approches écartées :

- **Avis : modération puis sans modération dans la même suite.** Plus longue, impose d'attendre 30 s entre deux avis, sans rien démontrer de plus pour une démo.
- **Avis : sans modération seulement.** Plus courte, mais ne montre jamais le marchand qui valide un avis.
- **Contact : envelopper le scénario `ContactForm` existant.** Peu de code, mais aucun réglage BO → effet FO.
- **Contact : réponse du marchand au fil.** Pas de réglage BO, et l'effet (e-mail) n'est pas visible en FO.

## Composants

### Pages BO (v9)

**`Pages/v9/BackOffice/Modules/ProductComments/Page`** (nouvelle) : on y arrive par `Modules\Page::openConfiguration('productcomments')`.

- `isModerated(): bool`, `setModerated(bool $on): void`, `save(): bool` (bouton `submitModerate`, attente de `.alert-success` sans lire son texte).
- `hasPendingReview(string $title): bool` : le titre figure dans la liste des avis en attente.
- `approveReview(string $title): bool` : suit le lien Approuver de la ligne.
- `isApprovedReview(string $title): bool` : le titre figure dans la liste des avis validés.
- `deleteReview(string $title): bool` : suit le lien Supprimer de la ligne, quelle que soit la liste (en attente ou validés). Sans effet (et `true`) quand l'avis n'existe pas.
- `deleteReviewsTitled(string $prefix): bool` : supprime les avis restés d'un run interrompu (titre commençant par `PrestaFlow review `).
- `uniqueReviewTitle(): string` (statique) : `PrestaFlow review <suffixe unique>`.

**`Pages/v9/BackOffice/Contacts/Page`** (nouvelle) : Paramètres de la boutique > Contact > Contacts.

- `goTo()` : navigation par le menu, jamais d'URL construite à la main.
- `hasContact(string $title): bool` : filtre de la grille sur le titre.
- `addContact(string $title): bool` : « Ajouter un contact » (lien avec jeton), titre saisi dans toutes les langues, « Enregistrer les messages » activé, pas d'e-mail (aucun mail envoyé), enregistrement.
- `deleteContact(string $title): bool` : supprime la ligne de ce titre (confirmation de la modale de grille). Sans effet (et `true`) quand le contact n'existe pas.

**`Pages/v9/BackOffice/CustomerService/Page`** (existante, enrichie)

- `openThreadFrom(string $email): bool` : ouvre le fil de cet expéditeur.
- `threadContains(string $text): bool` : le message est affiché dans le fil ouvert.
- `threadContactOf(string $email): ?string` : le contact (sujet) du fil.
- `deleteThreadFrom(string $email, bool $prefix = false): bool` : supprime le fil (lien de la ligne avec jeton), ou les fils dont l'e-mail commence par `$email`. Sans effet (et `true`) quand il n'existe pas.

### Pages FO (v9, Classic et Hummingbird)

**`FrontOffice\Product`** (existante), enrichie d'un bloc avis :

- `hasReviewForm(): bool` / `requireReviewForm()` : `SkipTestException` explicite (régler `PRESTAFLOW_PRODUCT`) si la fiche n'a pas le bloc d'avis.
- `postReview(string $title, string $content, int $grade = 5): bool` : ouvre la modale, note chaque critère, saisit titre et contenu, envoie, attend la modale de confirmation ou l'erreur.
- `getPostReviewError(): ?string` : erreur affichée par le module (refus du délai minimal compris).
- `isReviewAwaitingModeration(): bool` : la confirmation affichée est celle de l'avis modéré (message déclaré dans `messages`, traduit dans `fr.json`).
- `hasReview(string $title, int $timeout): bool` : le titre figure dans la liste d'avis, une fois son chargement AJAX terminé (une absence est donc significative).

**`FrontOffice\Contact`** (existante), enrichie :

- `getSubjects(): array` : `[id_contact => libellé]` du sélecteur de sujet.
- `subjectId(string $label): ?string` : logique pure sur la liste lue, testée unitairement.

Les sélecteurs qui diffèrent entre Classic et Hummingbird passent par `src/Themes/hummingbird.json` et la surcouche `src/Themes/hummingbird/9.0.json`. Les ajouts aux fichiers partagés avec le lot 4 (`fr.json`, `hummingbird.json`) restent minimes et en fin de fichier.

## Suites (`Tests/Suites/Modules/`)

**`ProductCommentsTest`** : groupes `modules`, `demo`, `productcomments`.

1. `EnsureModule(productcomments)`, client de test via `EnsureTestAccount` (connecté).
2. FO : fiche produit (`PRESTAFLOW_PRODUCT`, sinon le premier produit achetable) ; `SkipTestException` si elle n'a pas de formulaire d'avis, avant toute modification en BO.
3. BO : Module Manager → configuration. On retire les avis `PrestaFlow review …` restés d'un run interrompu, on mémorise l'état initial de la modération, puis on l'active et on enregistre.
4. FO : l'avis au titre unique est envoyé → confirmation « en attente de modération ». Le titre n'est pas dans la liste des avis.
5. BO : l'avis est dans la liste en attente → Approuver.
6. FO : le titre est dans la liste des avis de la fiche.
7. BO : suppression de l'avis, et remise de la modération dans son état initial.

**`ContactFormTest`** : groupes `modules`, `demo`, `contactform`.

1. `EnsureModule(contactform)`
2. BO : suppression des fils `pf-contact-demo-…` et du contact `PrestaFlow demo` restés d'un run interrompu, puis création de ce contact.
3. FO : page contact → `PrestaFlow demo` est dans les sujets. Envoi d'un message avec ce sujet, depuis un e-mail unique → confirmation.
4. BO : Service client → le fil de cet e-mail est listé ; ouvert, il affiche le texte du message.
5. BO : suppression du fil, puis du contact `PrestaFlow demo`. FO : le sujet a disparu.

Chaque suite porte une docblock qui explique le parcours et ce qu'il prouve, avec des libellés `it()` lisibles.

## État de la boutique et données

- Chaque suite fixe elle-même l'état dont elle a besoin et ne compte jamais sur une autre suite.
- `ProductCommentsTest` : titre d'avis unique par run ; l'avis est supprimé à la fin ; la modération retrouve son état initial.
- `ContactFormTest` : contact fixe `PrestaFlow demo`, nettoyé au début et à la fin ; e-mail unique par run ; fil supprimé à la fin. Les autres contacts et fils du marchand ne sont jamais touchés.

## Erreurs

- Module absent ou impossible à activer : le message explicite d'`EnsureModule`.
- Fiche produit sans bloc d'avis : `SkipTestException` qui dit de passer `product`.
- Envoi d'avis refusé : échec avec le message du module (le plus souvent le délai de 30 s entre deux runs).
- Avis introuvable dans la liste en attente, contact introuvable après création, sujet absent du formulaire : échec explicite avec le titre concerné.

## Validation

- **Tests unitaires PHPUnit** :
  - titre d'avis unique ;
  - `subjectId` ;
  - sélecteurs déclarés par les pages nouvelles ou enrichies ;
  - tests de structure des deux suites (groupes, `EnsureModule` avec le bon module).
- **Exécution réelle** de `ProductCommentsTest` et `ContactFormTest` sur `9.0.0-rc.1.test` (`PRESTAFLOW_LOCALE=fr`) :
  - en Classic, puis en Hummingbird (avec le verrou `.shop-theme.lock` partagé avec le lot 4) ;
  - deux fois de suite à chaque fois.

## Hors périmètre

- Parité v7 et v8
- Avis invités, critères d'avis, signalement d'abus, utilité des avis
- Réponse du marchand à un fil
- Lots 1, 2 et 4
- Documentation utilisateur sur prestaflow.io
