# TERRA SCOPE — Pitch de 5 minutes · Script oral

Fichier à projeter : `TERRA-SCOPE-pitch-5-minutes.pptx` (le même script figure dans les notes de chaque diapositive).

## Déroulé et minutage

| # | Moment | Durée | Fin à | Intervenant |
|---|---|---|---|---|
| 1 | La vision | 0:30 | 0:30 | Intervenant 1 |
| 2 | Le problème | 0:50 | 1:20 | Intervenant 1 |
| 3 | Pour qui ? | 0:50 | 2:10 | Intervenant 2 |
| 4 | Notre solution | 1:20 | 3:30 | Intervenant 2 |
| — | Démonstration en direct | 0:40 | 4:10 | Intervenant 3 |
| 5 | Impact et conclusion | 0:50 | 5:00 | Intervenant 3 |

Visez **4 min 45 en répétition** : le jour J, on parle toujours un peu plus lentement.

### Répartition de la parole

- **À trois** (recommandé) : comme dans le tableau. Chacun parle environ 1 min 20 à 2 min 10.
- **À quatre** :
  - Intervenant 1 : diapositives 1 et 2.
  - Intervenant 2 : diapositive 3.
  - Intervenant 3 : diapositive 4.
  - Intervenant 4 : démonstration et conclusion.
- **À deux** :
  - Intervenant 1 : diapositives 1, 2 et 3.
  - Intervenant 2 : diapositive 4, démonstration et conclusion.

Celui qui fait la démonstration tient la souris pendant la diapositive 4, pour basculer sans temps mort.

---

## Diapositive 1 — La vision · 0:30 · Intervenant 1

> Bonjour. Voici le Maroc, vu par les satellites de la NASA. Les points dorés sont les 22 villes que TERRA SCOPE analyse déjà.
>
> TERRA SCOPE est une plateforme d'aide à la décision agricole : elle transforme des données environnementales et satellitaires en informations que l'on peut vraiment utiliser.
>
> Notre idée tient en une phrase : observer la Terre, comprendre ses données, mieux décider.

## Diapositive 2 — Le problème · 0:50 · Intervenant 1

> Aujourd'hui, on décide souvent sans avoir toutes les informations.
>
> D'abord, l'agriculteur fait face à un climat qui varie et à un sol qu'il connaît mal. Ce graphique vient de notre application : à Meknès, les dernières années sont nettement plus chaudes que la normale.
>
> Ensuite, les données existent — satellites, modèles climatiques, cartes de sol — mais elles restent brutes et difficiles à interpréter.
>
> Enfin, celui qui veut investir dans un terrain ne sait pas toujours quoi examiner.
>
> Les données existent. Le défi, c'est de les rendre compréhensibles et utiles.

**Transition →** « Pour qui faisons-nous cela ? [Prénom de l'intervenant 2] va vous présenter nos deux profils. »

## Diapositive 3 — Pour qui ? · 0:50 · Intervenant 2

> TERRA SCOPE s'adresse d'abord aux agriculteurs. Voici Youssef, un persona construit pendant notre étude de marché. Il veut choisir les bonnes cultures, anticiper les contraintes du climat et mieux connaître ses terres.
>
> C'est notre priorité : la grande majorité de l'application est pensée pour lui.
>
> En complément, nous pensons à Amine, entrepreneur. Avant un investissement agricole ou immobilier, il veut examiner les caractéristiques environnementales d'un terrain.
>
> Deux profils différents, mais un même besoin : mieux décider.

**Transition →** « Alors, comment TERRA SCOPE les aide-t-il ? »

## Diapositive 4 — Notre solution · 1:20 · Intervenant 2

> Le principe est simple. Des données environnementales entrent dans TERRA SCOPE : le climat de la NASA, la végétation vue par satellite, les sols, le relief. TERRA SCOPE les analyse et les transforme en informations utiles.
>
> Quatre capacités, toutes visibles ici en captures réelles :
>
> 1. **La planification agricole.** TERRA SCOPE compare les rotations possibles sur trois saisons et propose les trois meilleures, avec leurs raisons et leurs limites.
> 2. **L'analyse climatique.** Comment le climat de votre zone a évolué depuis 1981, ville par ville.
> 3. **L'exploration géographique.** Une carte interactive du Maroc, région par région.
> 4. **Le diagnostic environnemental.** De premières informations pour examiner un terrain, en disant clairement ce qui est mesuré et ce qui ne l'est pas.
>
> Ce sont des aides à la décision, jamais des garanties de rendement ou de constructibilité.

**Transition →** « Le plus simple, c'est de vous le montrer. [Prénom de l'intervenant 3] ? »

## Démonstration en direct · 0:40 · Intervenant 3

Avant de commencer, gardez **deux onglets ouverts**, avec l'API (port 8010) et l'interface (port 8080) déjà démarrées.

| Temps | Action | À dire |
|---|---|---|
| 0–15 s | Onglet 1 : `http://localhost:8080/explore`. Cliquer la région **Fès-Meknès**, puis le profil **Agriculteur**. | « Je choisis ma région. TERRA SCOPE me montre les cultures connues ici. » |
| 15–35 s | Onglet 2, déjà chargé : `http://localhost:8080/planifier?city=13&last=durum_wheat&before=chickpea&plan=1`. Pointer les 3 rotations, puis une explication. | « À Meknès, après du blé dur, voici trois rotations sur trois saisons, chacune avec ses raisons. L'outil dit aussi quand sa confiance est faible. » |
| 35–40 s | Alt+Tab vers le diaporama, puis diapositive suivante. | « Voilà ce que nous voulons rendre possible. » |

**Plan B** : si le réseau ou l'API ne répond pas, restez sur la diapositive 4 et commentez les captures. Elles montrent les mêmes écrans réels.

## Diapositive 5 — Impact et conclusion · 0:50 · Intervenant 3

> Ce que TERRA SCOPE apporte : une information environnementale enfin accessible, des décisions agricoles mieux éclairées, et une meilleure compréhension des caractéristiques d'un territoire.
>
> Tout repose sur des données ouvertes et des méthodes scientifiques reconnues, avec une règle simple : dire clairement ce que l'on sait, et ce que l'on ne sait pas.
>
> Avec TERRA SCOPE, nous ne cherchons pas simplement à afficher des données. Nous voulons leur donner du sens pour ceux qui travaillent la terre.
>
> Merci pour votre attention.

*(Pause, puis inviter les questions.)*

---

## Ce qu'il ne faut pas dire

- Ne promettez **pas de rendement** et ne parlez pas d'économies d'eau chiffrées.
- Ne dites **pas qu'un terrain est « sûr » ou « constructible »**. L'inondation, les risques sismiques et la géotechnique sont affichés « Non évalué » dans l'application.
- **Youssef et Amine sont des personas**, pas des clients réels.
- **La pomme de terre** de Youssef figure dans le guide des 29 cultures, mais pas encore dans le planificateur de rotation.
- La NASA fournit des données ouvertes ; **elle ne soutient pas et ne valide pas** TERRA SCOPE.
- **« Bien-être du cultivateur »** n'existe pas dans l'application. Ce thème est donc absent de la présentation.

## Faits utilisés (vérifiés le 15/11/2026)

- **Couverture :** 22 villes de référence, avec les données climatiques NASA POWER de 1981 à 2025.
- **Meknès, après blé dur :** 3 rotations proposées, notées 90, 90 et 89 sur 100, avec une confiance « faible » affichée.
- **Écarts de température (diapositive 2) :** capture réelle de l'écran « Climat de ma zone » pour Meknès.
- **Images satellite :** NASA Blue Marble (avril 2004).
- **Limites administratives :** geoBoundaries, les mêmes fichiers que dans l'application.
- **Personas et photos :** reprises de la présentation NASA d'origine (`NASA.pptx`).
