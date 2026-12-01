# Plan — parité PS8 des modules natifs

Spec : `docs/superpowers/specs/2026-12-01-native-modules-parity-v8-design.md`

Commande de run (depuis le worktree) :

```bash
PRESTAFLOW_PS_VERSION=8.1.7 PRESTAFLOW_LOCALE=fr PRESTAFLOW_FO_URL=https://8.1.7.test/ PRESTAFLOW_BO_URL=https://8.1.7.test/admin-dev/ ./bin/prestaflow run src/Tests/Suites/Modules/<Suite>Test.php
```

## Tâche 1 — Classes v8 minces (TDD)

1. Écrire `tests/Unit/Pages/V8ModulePagesTest.php`. Pour chaque page parmi `BackOffice\Modules\{Blockwishlist,EmailSubscription,FacetedSearch,ProductComments,CustomText,FeaturedProducts,ImageSlider}`, `FrontOffice\Wishlist` et `FrontOffice`, le test vérifie que la classe v8 existe et étend la classe v9.
2. Le test échoue.
3. Créer les 8 classes v8 vides (`class Page extends V9Page {}`) et rebaser `v8\FrontOffice\Page` sur v9.
4. `vendor/bin/phpunit --testsuite Unit` passe au vert.

## Tâche 2 — Lot 1 sur 8.1.7 : Wishlist, Newsletter

Exécuter les deux suites. Pour chaque échec : diagnostic (capture, DOM de 8.1.7), surcharge v8 commentée, assertion unitaire du sélecteur surchargé, puis nouvelle exécution.

## Tâche 3 — Lot 2 : Search, FacetedSearch

Même boucle que la tâche 2. Point d'attention : ps_facetedsearch 3.16.1 (formulaire d'administration).

## Tâche 4 — Lot 3 : ProductComments, ContactForm

Même boucle.

## Tâche 5 — Lot 4 : CustomText, FeaturedProducts, ImageSlider

Même boucle. Point d'attention : ps_imageslider 3.1.4.

## Tâche 6 — Validation finale

1. Les 9 suites, deux fois de suite chacune, sont vertes.
2. Restaurer le dump de base pris avant les exécutions, puis vérifier le mot de passe administrateur, conservé dans le dump.
3. La suite Unit est verte.
4. Proposer le commit et la PR vers `dev`, sans les faire avant l'accord de l'utilisateur.
