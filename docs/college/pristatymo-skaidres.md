# SKAIDRIŲ TURINYS
## Šeimos tikslų ir apdovanojimų valdymo sistema

Šis failas skirtas pasiruošti pristatymui iki 10 minučių. Turinys pritaikytas 8-10 skaidrių struktūrai.

---

## 1 skaidrė. Projekto pavadinimas

**Šeimos tikslų ir apdovanojimų valdymo sistema**

Galima pasakyti:

> Šio projekto tikslas buvo sukurti sistemą, kuri padėtų šeimai patogiau valdyti vaikų užduotis, motyvaciją, pažangą ir apdovanojimus. Sistema leidžia tėvams kurti tikslus ir prizus, o vaikams matyti savo pažangą ir siekti atlygio.

---

## 2 skaidrė. Sprendžiama problema

Pagrindiniai punktai:

- Vaikų motyvacija dažnai būna nenuosekli.
- Tėvams sunku sekti pažangą ir susitarimus.
- Trūksta aiškaus ryšio tarp pastangų ir atlygio.
- Reikia sistemos, kuri struktūruotų šį procesą.

Galima pasakyti:

> Praktikoje daugelyje šeimų užduotys, pažanga ir apdovanojimai valdomi neformaliai. Dėl to vaikui trūksta aiškumo, o tėvams sunku sekti, kas jau atlikta, kas dar laukia ir kaip palaikyti motyvaciją ilgiau.

---

## 3 skaidrė. Sistemos naudotojai

Pagrindiniai naudotojai:

- Tėvas / mama
- Vaikas

Tėvų funkcijos:

- kurti tikslus;
- kurti apdovanojimus;
- tvirtinti vaikų veiksmus;
- stebėti pažangą.

Vaikų funkcijos:

- matyti tikslus;
- atlikti užduotis;
- kaupti `Lemo`;
- išsipirkti prizus;
- siūlyti naujus tikslus ir apdovanojimus.

---

## 4 skaidrė. Pagrindinės funkcijos

Pagrindiniai punktai:

- šeimos narių valdymas;
- tikslų kūrimas ir redagavimas;
- apdovanojimų kūrimas ir išpirkimas;
- pažangos sekimas;
- serijų (`streak`) logika;
- weekly insight ir next best action logika.

Galima pasakyti:

> Sistema neapsiriboja vien tik tikslų sąrašu. Ji taip pat turi pažangos logiką, serijų mechanizmą, apdovanojimų ekonomiką ir papildomus pasiūlymus, kurie padeda naudotojui suprasti, koks turėtų būti kitas žingsnis.

---

## 5 skaidrė. Naudotos technologijos

Pagrindiniai punktai:

- `Laravel`
- `Vue.js`
- `Inertia.js`
- `MySQL`
- `PHPUnit`
- `Vite`

Galima pasakyti:

> Projekto serverio daliai naudojau Laravel karkasą, o vartotojo sąsajai, Vue.js su Inertia.js. Testavimui naudojau PHPUnit, kuris leido automatizuoti svarbiausių verslo taisyklių tikrinimą.

---

## 6 skaidrė. Sistemos demonstravimas

Čia verta parodyti trumpą gyvą eigą:

1. Tėvas sukuria tikslą.
2. Tėvas sukuria apdovanojimą.
3. Vaikas mato tikslą.
4. Vaikas atlieka tikslą.
5. Vaikas gauna `Lemo`.
6. Vaikas išsiperka prizą arba siūlo naują prizą.

Galima pasakyti:

> Demonstracijoje parodysiu pagrindinį naudotojo scenarijų: kaip tėvas sukuria tikslą ir apdovanojimą, kaip vaikas atlieka tikslą, gauna virtualią valiutą ir kaip ši pažanga panaudojama prizų sistemoje.

---

## 7 skaidrė. Testavimo strategija

Pagrindiniai punktai:

- vienetų testai;
- funkcinis testavimas;
- rankinis scenarijų testavimas;
- regresinis testavimas.

Galima pasakyti:

> Testavimui pasirinkau mišrią strategiją. Didžiausią dėmesį skyriau vienetų testams, nes jie leidžia tiksliai patikrinti verslo logiką. Papildomai buvo atliekamas funkcinis ir rankinis testavimas, siekiant įsitikinti, kad sistema realiai veikia naudotojo požiūriu.

---

## 8 skaidrė. Vienetų testai

Pagrindiniai punktai:

- testuoti `StreakService`
- testuoti `StarterPackService`
- testuoti `NextBestActionService`
- testuoti `WeeklyInsightService`
- iš viso daugiau nei minimalus reikalaujamas kiekis

Galima pasakyti:

> Vienetų testais tikrinau ne tik bazinius scenarijus, bet ir verslo taisyklių kraštinius atvejus, pavyzdžiui, 30 dienų freeze logiką, veiksmų prioritetų nustatymą ar savaitinių įžvalgų generavimą.

---

## 9 skaidrė. Testų paleidimo rezultatai

Rekomenduojama parodyti terminalo ekrano nuotrauką arba gyvai terminale:

```bash
php artisan test tests/Unit/StarterPackServiceTest.php tests/Unit/NextBestActionServiceTest.php tests/Unit/WeeklyInsightServiceTest.php tests/Unit/StreakFreezeTest.php
```

Galima pasakyti:

> Projekto metu buvo paleistas automatizuotas vienetų testų rinkinys, kuris patvirtino, kad svarbiausi logikos moduliai veikia teisingai. Tai sumažina regresijų riziką ir leidžia saugiau plėsti projektą ateityje.

---

## 10 skaidrė. Išvados

Pagrindiniai punktai:

- sukurta veikianti sistema;
- įgyvendintas pagrindinis funkcionalumas;
- parengtas testavimo planas;
- sukurti ir paleisti vienetų testai;
- sistema tinkama tolesniam vystymui.

Galima pasakyti:

> Apibendrinant, projekto metu buvo sukurta veikianti šeimos tikslų ir apdovanojimų valdymo sistema, apimanti ne tik pagrindinį funkcionalumą, bet ir pažangos bei rekomendacijų logiką. Taip pat buvo parengtas testavimo planas ir įgyvendinti vienetų testai, kurie padeda užtikrinti sistemos kokybę.

---

## Papildomas patarimas pristatymui

Kad pristatymas tilptų į 10 minučių, siūloma orientacinė struktūra:

- 2 min. problema ir sistemos idėja
- 2 min. architektūra ir technologijos
- 2 min. pagrindinis funkcionalumas
- 2 min. testavimo strategija ir unit testai
- 2 min. demo ir išvados

Svarbu nekalbėti per daug apie kiekvieną smulkmeną. Geriau aiškiai parodyti:

- kokią problemą sprendei;
- ką sistema daro;
- kaip ją testavai;
- ką pavyko pasiekti.
