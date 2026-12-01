# AI Weekly Planner algoritmo priedas

Šis priedas skirtas dokumentacijai apie paslėptą `/parents/ai-planner` modulį. Modulis nėra įtrauktas į pagrindinį meniu, bet veikia realioje prisijungusio tėvo aplinkoje ir naudoja tik projekto duomenis: vaikus, tikslų istoriją, aktyvų krūvį, `streak` būseną ir tikslų pasiūlymų katalogą.

## Sprendžiama problema

Algoritmo tikslas yra automatiškai sudaryti savaitės tikslų planą šeimai. Sistema turi parinkti kelis tikslus kiekvienam vaikui taip, kad planas būtų įvykdomas, subalansuotas tarp vaikų, neperkrautų aktyviais tikslais, palaikytų serijas ir kartu nekartotų tų pačių užduočių.

## Duomenų reprezentacija

Kiekvienas vaikas aprašomas profiliu:

- aktyvių ir laukiančių tikslų skaičius;
- įvykdytų tikslų dalis;
- vidutinis ir rekomenduojamas `Lemo` sudėtingumas;
- dabartinis `streak`;
- paskutinio atlikimo data;
- anksčiau atliktų tikslų kategorijos;
- paskutinių tikslų pavadinimai, naudojami pasikartojimams mažinti.

Kandidato į tikslą įvertinimas skaičiuojamas pagal:

- sudėtingumo atitikimą vaiko istorijai;
- tekstinį panašumą su anksčiau sėkmingais tikslais;
- kategorijos atitikimą vaiko istorijai;
- naujumą;
- tinkamumą rutinai;
- pasirinktą fokusą: `balanced`, `recovery`, `challenge` arba `streak`.

## Genetinis planavimo algoritmas

Vienas genomas reiškia visą savaitės planą: kiekvienam vaikui parenkami keli tikslų kandidatų indeksai. Populiacija sudaroma atsitiktinai, bet kandidatai renkami pagal svorį, kuris priklauso nuo individualaus kandidato balo.

Algoritmo eiga:

1. Sugeneruojama pradinė populiacija.
2. Kiekvienas planas įvertinamas fitness funkcija.
3. Geriausi planai perkeliami į kitą kartą kaip elitas.
4. Nauji planai kuriami kryžminant du tėvinius planus.
5. Dalis planų mutuoja pakeičiant vieną vaiko tikslą kitu kandidatu.
6. Po kelių kartų grąžinami trys geriausi skirtingi planai.

## Fitness formulė

Naudojama normalizuota formulė:

```text
score = 0.52*fit + 0.14*diversity + 0.14*fairness + 0.12*streak_support + 0.08*novelty - 0.12*duplicate_penalty - 0.18*overload_penalty
```

Komponentai:

- `fit`: kiek tikslai atitinka konkretaus vaiko istoriją ir rekomenduojamą sunkumą.
- `diversity`: kiek plano kategorijos įvairios visos šeimos mastu.
- `fairness`: kiek subalansuotas `Lemo` krūvis tarp vaikų.
- `streak_support`: ar planas palaiko rutininius tikslus vaikams, kuriems reikia nuoseklumo.
- `novelty`: ar planas vengia neseniai kartotų tikslų.
- `duplicate_penalty`: bauda už vienodus pavadinimus tame pačiame plane.
- `overload_penalty`: bauda, jei vaikas jau turi daug aktyvių tikslų ir planas dar labiau jį apkrauna.

## Baseline palyginimas

Modulis šalia genetinio plano rodo du bazinius palyginimus:

- `Random baseline`: atsitiktinai parenka tikslus iš kandidatų sąrašo be globalios optimizacijos.
- `Rule-based greedy baseline`: kiekvienam vaikui parenka aukščiausiai įvertintus individualius tikslus, bet neoptimizuoja viso šeimos plano.
- `Genetic planner`: optimizuoja visą šeimos planą su kryžminimu, mutacija ir fitness funkcija.

Toks palyginimas leidžia parodyti, kad genetinis algoritmas nėra tik atsitiktinis ar paprastas taisyklių rinkinys. Jis vertina bendrą planą ir gali pasirinkti ne visada individualiai aukščiausią tikslą, jei tai pagerina šeimos plano balansą, įvairovę ar sumažina perkrovą.

## Integracija į produktą

Pagrindiniai failai:

- `app/Services/AiWeeklyPlannerService.php`: savarankiškai implementuotas genetinis algoritmas, fitness skaičiavimas, baseline palyginimas ir plano pritaikymas.
- `app/Http/Controllers/Ui/AiPlannerPageController.php`: paslėpto puslapio ir plano pritaikymo valdiklis.
- `resources/js/Pages/Parents/AiPlanner.vue`: vartotojo sąsaja su planų variantais, formule, baseline rezultatais ir `Apply full plan` veiksmu.
- `routes/web.php`: paslėpti `/parents/ai-planner` ir `/parents/ai-planner/apply` maršrutai.

Plano pritaikymo metu sistema sukuria aktyvius tikslus visiems pasirinktame plane esantiems vaikams. Tikslai kuriami prisijungusio tėvo vardu, o DI modulis nenaudoja jokių išorinių dirbtinio intelekto API, paruoštų modelių ar bibliotekų, kurios automatiškai įgyvendintų algoritmą.

## Stipriosios ir silpnosios pusės

Stipriosios pusės:

- algoritmas veikia realioje svetainės aplinkoje;
- sprendimas optimizuoja visą šeimos planą, o ne vieną tikslą;
- rezultatas paaiškinamas metrikomis ir baseline palyginimu;
- implementacija parašyta savarankiškai projekto kode.

Silpnosios pusės:

- rezultatai priklauso nuo turimos tikslų istorijos kiekio;
- kandidatų katalogas yra ribotas;
- fitness svoriai parinkti rankiniu būdu ir dar nėra automatiškai mokomi;
- šiuo metu nėra ilgalaikio A/B testo su realiais naudotojų rezultatais.

Galimi patobulinimai:

- svorius adaptuoti pagal realų tikslų užbaigimo dažnį;
- pridėti sezoniškumo ir savaitės dienų planavimą;
- leisti tėvui redaguoti planą prieš pritaikymą;
- kaupti algoritmo siūlymų priėmimo ir atmetimo istoriją.
