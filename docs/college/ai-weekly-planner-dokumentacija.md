# Dirbtinio intelekto algoritmo įgyvendinimas realioje internetinės svetainės aplinkoje

## AI Weekly Planner modulis sistemoje „Hold My Lemonade“

Autorius: [įrašyti vardą ir pavardę]  
Studijų programa: [įrašyti]  
Dalykas: [įrašyti]  
Dėstytojas: [įrašyti]  
Data: [įrašyti]

---

## Santrauka

Šiame darbe aprašau savarankiškai įgyvendintą dirbtinio intelekto algoritmą realioje internetinės svetainės aplinkoje. Pasirinkta sistema yra „Hold My Lemonade“: šeimos tikslų, vaikų motyvacijos ir virtualių apdovanojimų valdymo svetainė. Joje tėvai kuria vaikams tikslus, stebi pažangą, o vaikai kaupia virtualią valiutą `Lemo` ir gali siekti apdovanojimų.

Darbo metu sukūriau paslėptą tėvų zonos modulį `/parents/ai-planner`, pavadintą „AI Weekly Planner“. Šis modulis automatiškai sugeneruoja savaitės tikslų planus, remdamasis šeimos duomenimis: vaikų tikslų istorija, aktyviu krūviu, `streak` informacija ir vidiniu tikslų pasiūlymų katalogu. Algoritmas sudaro kelis planų variantus, juos įvertina ir parodo geriausius.

Sprendimui įgyvendinti naudojau savarankiškai parašytą genetinį planavimo algoritmą. Nebuvo naudoti jokie paruošti DI modeliai, išorinės DI API ar bibliotekos, kurios pačios realizuotų visą algoritmą. Visa pagrindinė logika yra mano parašyta projekto kode, faile `AiWeeklyPlannerService`.

Be plano generavimo, modulyje pridėjau galimybę vienu veiksmu „Apply full plan“ sukurti visus pasirinkto plano tikslus duomenų bazėje. Dėl to modulis nėra tik demonstracinis, bet gali būti naudojamas kaip reali sistemos funkcija.

## 1. Įvadas

Dirbtinio intelekto metodai dažnai naudojami tada, kai sistema turi pasirinkti vieną iš kelių galimų variantų. Tokie sprendimai ypač tinka rekomendacijų, planavimo ir optimizavimo uždaviniams. Šiame darbe pasirinkau būtent tokį atvejį: ne teorinį pavyzdį, o realią svetainės funkciją.

„Hold My Lemonade“ sistemoje tėvai reguliariai turi nuspręsti, kokius tikslus vaikams skirti kitai savaitei. Praktikoje tai nėra taip paprasta, kaip gali atrodyti. Vienam vaikui gali tikti didesnis iššūkis, kitam tuo metu reikia lengvesnio plano. Taip pat svarbu išlaikyti balansą tarp vaikų, vengti per didelio krūvio ir nekartoti tų pačių užduočių.

Dėl to pasirinkau sukurti DI modulį, kuris automatiškai sugeneruotų savaitės planą šeimai. Šis modulis integruotas į realią prisijungusio tėvo zoną, bet kol kas nėra įtrauktas į viešą meniu. Taip galėjau parodyti realią integraciją į produktą, bet kartu išlaikyti funkciją kaip prototipą ir akademinį darbą.

## 2. Darbo tikslas ir uždaviniai

Darbo tikslas: sukurti savarankišką dirbtinio intelekto algoritmą, integruotą į veikiančią internetinę sistemą, ir aprašyti jo veikimą, pritaikymą bei vertinimą.

Uždaviniai:

- išanalizuoti, kurioje sistemos vietoje DI algoritmas sukurtų realią naudą;
- pasirinkti algoritmą, kuris būtų pakankamai turiningas ir neapsiribotų paprastu rule-based sprendimu;
- savarankiškai įgyvendinti algoritmą projekto kode;
- integruoti jį į prisijungusio vartotojo aplinką;
- sukurti sąsają plano peržiūrai ir pritaikymui;
- pridėti baseline palyginimą su paprastesniais metodais;
- parašyti testus ir įvertinti sprendimo kokybę.

## 3. Pasirinkta reali aplinka

Sistema „Hold My Lemonade“ sukurta naudojant `Laravel`, `Vue.js`, `Inertia.js`, `MySQL`, `Vite` ir `PHPUnit`. Backend dalis atsakinga už duomenų logiką, autentifikaciją ir verslo taisykles, o frontend dalis, už sąsają prisijungusiems tėvams ir vaikams.

DI modulis integruotas kaip paslėptas puslapis:

```text
/parents/ai-planner
```

Prieiga prie šio puslapio suteikiama tik prisijungusiam vartotojui su `parent` role. Tai svarbu, nes algoritmas naudoja šeimos istorinius duomenis ir gali kurti tikrus tikslus vaikams. Tokia integracija atitinka užduoties reikalavimą, nes algoritmas veikia realioje svetainės aplinkoje, o ne kaip atskiras lokalus skriptas.

Pagrindiniai failai:

- `app/Services/AiWeeklyPlannerService.php`
- `app/Http/Controllers/Ui/AiPlannerPageController.php`
- `resources/js/Pages/Parents/AiPlanner.vue`
- `routes/web.php`
- `tests/Feature/Parents/AiPlannerPageTest.php`
- `tests/Unit/AiWeeklyPlannerServiceTest.php`

## 4. Kodėl pasirinktas genetinis algoritmas

Iš pradžių buvo galima rinktis paprastesnį variantą, pavyzdžiui, random generatorių ar rule-based rekomendatorių. Tačiau tokie sprendimai būtų per silpni, nes dažniausiai parenka tik vieną gerą tikslą arba remiasi keliomis fiksuotomis taisyklėmis. Šiuo atveju reikėjo optimizuoti visą savaitės planą šeimai.

Genetinį algoritmą pasirinkau todėl, kad planavimo uždavinys yra kombinatorinis. Kiekvienam vaikui yra keliolika kandidatų, o pasirinkti reikia kelių tikslų rinkinį. Be to, reikia vertinti ne tik kiekvieno tikslo kokybę atskirai, bet ir bendrą plano balansą, įvairovę ir vaikų apkrovą.

Genetinis algoritmas leidžia:

- generuoti daug galimų planų;
- įvertinti juos bendru fitness balu;
- išlaikyti geriausius sprendimus;
- kurti naujus sprendimus kryžminimo būdu;
- tyrinėti naujas kombinacijas mutacijos metu.

Manau, kad toks algoritmas yra prasmingesnis už paprastą greedy ar random metodą ir geriau atitinka akademinės užduoties tikslą.

## 5. Naudojami duomenys

Algoritmas naudoja tik projekto viduje esančius duomenis. Jokie išoriniai DI servisai ar modeliai nėra naudojami.

Naudojami duomenų tipai:

- vaikų sąrašas šeimoje;
- aktyvūs, laukiantys ir užbaigti tikslai;
- tikslų pavadinimai ir aprašymai;
- `target_lemo` reikšmės;
- tikslų sukūrimo ir užbaigimo datos;
- `streak` būsena;
- paskutinės veiklos data;
- lokalizuotas tikslų pasiūlymų katalogas.

Vidinis tikslų katalogas saugomas JSON formatu. Jame aprašytos kategorijos, pavadinimai, aprašymai ir rekomenduojamas `Lemo` dydis. Tačiau katalogas nėra pats algoritmas: jis tik pateikia galimus kandidatus, o sprendimą, ką pasirinkti konkrečiam vaikui, priima mūsų realizuotas kodas.

## 6. Vaiko profilio sudarymas

Prieš generuodamas planus algoritmas kiekvienam vaikui sudaro profilį. Profilis reikalingas tam, kad sistema galėtų priimti labiau personalizuotą sprendimą.

Vaiko profilyje skaičiuojama:

- aktyvių tikslų skaičius;
- laukiančių tikslų skaičius;
- bendras užbaigtų tikslų kiekis;
- užbaigimo dažnis;
- rekomenduojamas `Lemo` sunkumas;
- dabartinis `streak`;
- paskutinio užbaigto tikslo data;
- kategorijos, kuriose vaikas anksčiau buvo sėkmingas;
- paskutinių tikslų pavadinimai.

Rekomenduojamas sunkumas apskaičiuojamas pagal istoriją. Jei vaikas dažnai užbaigia tikslus, sistema gali siūlyti šiek tiek didesnį iššūkį. Jei užbaigimo dažnis mažas arba aktyvių tikslų jau daug, siūlomi lengvesni tikslai.

Tokiu būdu tas pats tikslų katalogas skirtingiems vaikams duoda skirtingus rezultatus, o planas nėra vienodas visai šeimai.

## 7. Kandidatų vertinimas

Kiekvienas katalogo tikslas vertinamas konkretaus vaiko kontekste. Kandidato balas skaičiuojamas pagal kelis kriterijus:

- `difficulty_fit`: ar tikslas atitinka rekomenduojamą sunkumą;
- `text_similarity`: ar tikslas panašus į anksčiau sėkmingus tikslus;
- `category_affinity`: ar vaikas buvo sėkmingas šioje kategorijoje;
- `novelty`: ar tikslas nėra neseniai kartotas;
- `habit_fit`: ar tikslas tinkamas rutinos palaikymui;
- `focus_boost`: papildomas balas pagal pasirinktą fokusą;
- `load_penalty`: bauda už per sunkų tikslą esant didelei apkrovai.

Naudojama tokia formulė:

```text
base_score =
    0.34*difficulty_fit
  + 0.18*text_similarity
  + 0.16*category_affinity
  + 0.16*novelty
  + 0.08*habit_fit
  + focus_boost
  - load_penalty
```

Po įvertinimo kiekvienam vaikui paliekami geriausi kandidatai. Taip sumažinama paieškos erdvė ir genetinis algoritmas gali dirbti su prasmingesniais variantais.

## 8. Plano reprezentacija ir algoritmo eiga

Vienas genomas reiškia visą šeimos savaitės planą. Jis aprašo, kurie kandidatai parenkami kiekvienam vaikui. Jei kiekvienam vaikui planuojami du tikslai, genomas saugo po du kandidatų indeksus kiekvienam vaikui.

Algoritmo eiga:

1. Įkeliami šeimos, tikslų ir `streak` duomenys.
2. Kiekvienam vaikui sudaromas profilis.
3. Sugeneruojami ir įvertinami kandidatų sąrašai.
4. Sukuriama pradinė populiacija iš atsitiktinių, bet svoriškai parinktų planų.
5. Kiekvienoje kartoje planai įvertinami fitness funkcija.
6. Geriausi planai perkeliami į kitą kartą kaip elitas.
7. Nauji planai kuriami kryžminimo būdu iš dviejų tėvinių planų.
8. Dalis planų mutuoja, pakeičiant vieną kandidatą kitu.
9. Po kelių iteracijų grąžinami geriausi skirtingi planai.

Naudojamas elitizmas, turnyrinė atranka, kryžminimas ir mutacija. Šie komponentai leidžia vienu metu išlaikyti gerus sprendimus ir ieškoti naujų kombinacijų.

## 9. Fitness funkcija

Pagrindinis viso algoritmo vertinimo mechanizmas yra fitness funkcija:

```text
score =
    0.52*fit
  + 0.14*diversity
  + 0.14*fairness
  + 0.12*streak_support
  + 0.08*novelty
  - 0.12*duplicate_penalty
  - 0.18*overload_penalty
```

Galutinis rezultatas konvertuojamas į skalę nuo 0 iki 100.

Komponentų reikšmės:

- `fit`: kaip gerai planas atitinka vaikų istoriją;
- `diversity`: kategorijų įvairovė visos šeimos plane;
- `fairness`: `Lemo` krūvio balansas tarp vaikų;
- `streak_support`: ar plane yra rutininių tikslų tiems, kuriems to reikia;
- `novelty`: ar planas nėra pernelyg pasikartojantis;
- `duplicate_penalty`: bauda už tų pačių pavadinimų kartojimą;
- `overload_penalty`: bauda už vaikų perkrovimą.

Didžiausias svoris skirtas `fit`, nes tikslai pirmiausia turi tikti konkrečiam vaikui. Tačiau vien to nepakanka, todėl vertinamas ir bendras plano balansas.

## 10. Baseline palyginimas

Kad būtų galima parodyti, jog genetinis algoritmas duoda pridėtinę vertę, modulyje įtrauktas baseline palyginimas.

Naudojami trys metodai:

- `Random baseline`: kandidatai parenkami atsitiktinai;
- `Rule-based greedy baseline`: kiekvienam vaikui parenkami individualiai aukščiausiai įvertinti tikslai;
- `Genetic planner`: optimizuojamas visas šeimos planas.

Random baseline rodo žemiausią atskaitos tašką. Greedy baseline yra stipresnis, nes remiasi individualiais balais. Genetinis algoritmas turėtų būti geresnis tada, kai bendras plano balansas yra svarbesnis už vien individualų tikslo rezultatą.

Šis palyginimas svarbus ir dokumentacijai, ir demonstracijai, nes padeda parodyti, kad sprendimas nėra tik keli `if/else`.

## 11. Integracija į sistemą

Algoritmas įgyvendintas backend pusėje. `AiPlannerPageController` patikrina, ar vartotojas yra tėvas, perskaito įvesties parametrus ir kviečia `AiWeeklyPlannerService`. Servisas grąžina planus, metrikas, fitness formulę ir baseline rezultatus. Šie duomenys atvaizduojami Vue puslapyje.

Vartotojo sąsajoje tėvas gali pasirinkti:

- fokusą (`balanced`, `recovery`, `challenge`, `streak`);
- tikslų skaičių kiekvienam vaikui;
- kuriuos vaikus įtraukti į planą.

Puslapis rodo:

- šeimos santrauką;
- algoritmo parametrus;
- fitness formulę;
- baseline palyginimą;
- vaikų profilius;
- tris sugeneruotus planus;
- kiekvieno tikslo paaiškinimą.

Tokiu būdu DI modulis tampa aiškesnis ir lengviau suprantamas vartotojui.

## 12. „Apply full plan“ funkcija

Svarbi šio darbo dalis yra ne tik plano generavimas, bet ir jo pritaikymas realioje sistemoje. Todėl pridėtas mygtukas „Apply full plan“.

Jo veikimo logika:

1. Vartotojas pasirenka vieną iš sugeneruotų planų.
2. Frontend siunčia plano rangą, fokusą, vaikų sąrašą, tikslų skaičių ir seed reikšmę.
3. Backend iš naujo sugeneruoja planą su tais pačiais parametrais.
4. Pagal planą sukuriami visi `Goal` įrašai.
5. Tikslai sukuriami kaip aktyvūs ir priskiriami atitinkamiems vaikams.
6. Vartotojas nukreipiamas į aktyvių šeimos tikslų puslapį.

Svarbu, kad serveris pats perskaičiuoja planą ir nepasitiki vien frontend duomenimis. Tai sumažina riziką, kad kas nors rankiniu būdu pakeistų užklausą ir sukurtų neteisingus tikslus.

## 13. Savarankiškumo pagrindimas

Šis darbas atitinka užduoties reikalavimą, nes algoritmas įgyvendintas savarankiškai. Nebuvo naudoti:

- iš anksto paruošti DI modeliai;
- išorinės DI API;
- aukšto lygio bibliotekos, automatiškai realizuojančios genetinį algoritmą ar rekomendavimo sistemą.

Savarankiškai parašyta:

- vaiko profilio sudarymo logika;
- teksto tokenizavimas;
- kategorijų klasifikavimas;
- kandidato vertinimas;
- pradinės populiacijos formavimas;
- svorinis atsitiktinis pasirinkimas;
- turnyrinė atranka;
- kryžminimas;
- mutacija;
- fitness funkcija;
- baseline palyginimas;
- plano pritaikymas duomenų bazėje.

Naudotos technologijos, tokios kaip Laravel ar Vue, yra bendros paskirties programavimo priemonės, bet ne DI varikliai.

## 14. Testavimas

Sprendimas testuojamas naudojant PHPUnit. Parašyti tiek funkciniai, tiek vienetiniai testai.

Svarbiausi tikrinami scenarijai:

- tėvas gali atidaryti paslėptą AI Planner puslapį;
- vaikas negali jo atidaryti;
- servisas sugeneruoja tris planus;
- grąžinama fitness formulė ir baseline rezultatai;
- paspaudus „Apply full plan“ sukuriami tikslai duomenų bazėje.

Paleisto pilno testų rinkinio rezultatas:

```text
Tests: 94 passed (472 assertions)
```

Taip pat paleistas frontend build:

```text
npm run build -> PASS
```

Tai rodo, kad sprendimas ne tik teoriškai aprašytas, bet ir techniškai veikia projekto aplinkoje.

## 15. Stipriosios pusės

Pirma stiprioji pusė: reali integracija. Algoritmas veikia ne izoliuotai, o prisijungusio vartotojo svetainės aplinkoje ir gali sukurti realius tikslus.

Antra stiprioji pusė: planuojamas visas šeimos planas, o ne tik vieno tikslo rekomendacija. Tai leidžia vertinti balansą tarp vaikų.

Trečia stiprioji pusė: paaiškinamumas. Vartotojui rodomi ne tik rezultatai, bet ir metrikos, formulė bei baseline palyginimas.

Ketvirta stiprioji pusė: savarankiškas kodas. Visa DI logika realizuota projekto viduje.

## 16. Silpnosios pusės ir patobulinimai

Silpnybės:

- jei šeima turi mažai istorinių duomenų, personalizacija tampa silpnesnė;
- fitness svoriai parinkti rankiniu būdu;
- algoritmas planuoja tikslų rinkinį, bet ne savaitės kalendorių;
- rezultatų kokybė priklauso nuo katalogo įvairovės.

Galimi patobulinimai:

- automatiškai adaptuoti fitness svorius pagal realų naudojimą;
- kaupti, kuriuos DI pasiūlymus tėvai priima ar atmeta;
- planuoti ne tik tikslų rinkinį, bet ir dienas;
- leisti tėvui redaguoti planą prieš jį pritaikant.

## 17. Išvada

Šiame darbe įgyvendintas savarankiškas dirbtinio intelekto algoritmas realioje internetinės svetainės aplinkoje. Sukurtas AI Weekly Planner modulis analizuoja šeimos duomenis, generuoja savaitės tikslų planus, vertina juos genetinio algoritmo pagrindu ir leidžia vartotojui pritaikyti pasirinktą planą sistemoje.

Sprendimas atitinka užduoties kriterijus, nes jis:

- realizuotas realioje internetinėje aplinkoje;
- nenaudoja išorinių DI API ar paruoštų modelių;
- turi reikšmingą savarankiško programinio kodo kiekį;
- apima ne tik algoritmą, bet ir jo integraciją, sąsają, testavimą ir analizę.

Mano nuomone, šis modulis gali būti toliau vystomas kaip būsima vieša produkto funkcija, tačiau jau dabar jis tinka kaip akademinis pavyzdys, rodantis dirbtinio intelekto algoritmo pritaikymą realiame programinės įrangos projekte.
