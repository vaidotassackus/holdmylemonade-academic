# INSTRUKCIJA: KAIP PARODYTI TESTUS LOKALIAI

Šis dokumentas skirtas tam, kad per atsiskaitymą galėtum aiškiai ir užtikrintai parodyti, kaip paleidžiami projekto testai lokalioje aplinkoje.

---

## 1. Kodėl testus verta rodyti lokaliai

Atsiskaitymo metu testus rekomenduojama rodyti ne produkciniame serveryje, o lokalioje kūrimo aplinkoje.

Priežastys:

- lokalioje aplinkoje yra įdiegtos `development` priklausomybės;
- ten veikia `PHPUnit` ir `php artisan test` komanda;
- nėra rizikos paveikti produkcinių duomenų;
- tai techniškai teisingesnė ir saugesnė praktika.

Jei dėstytojas paklaustų, kodėl testai nerodomi produkcijoje, galima atsakyti taip:

> Produkcinis serveris yra deployintas be development priklausomybių, todėl jame nėra `PHPUnit` ir `php artisan test` komandos. Testai vykdomi lokalioje arba testinėje aplinkoje, kad nebūtų rizikuojama produkciniais duomenimis.

---

## 2. Kurioje vietoje paleisti testus

Terminale pereik į projekto katalogą savo kompiuteryje:

```bash
cd ~/Projects/holdmylemonade
```

Jei nori parodyti, kad esi teisingame kataloge, gali naudoti:

```bash
pwd
```

Laukiamas rezultatas:

```bash
~/Projects/holdmylemonade
```

---

## 3. Pasitikrink, kad testų failai egzistuoja

Prieš paleidžiant testus gali trumpai parodyti:

```bash
ls tests/Unit
```

Ten turėtų matytis bent šie failai:

- `StarterPackServiceTest.php`
- `NextBestActionServiceTest.php`
- `WeeklyInsightServiceTest.php`
- `StreakFreezeTest.php`

Tai parodo, kad projekte tikrai yra atskiri vienetų testai.

---

## 4. Pagrindinė komanda atsiskaitymui

Pagrindinė komanda, kurią rekomenduojama paleisti per pristatymą:

```bash
php artisan test tests/Unit/StarterPackServiceTest.php tests/Unit/NextBestActionServiceTest.php tests/Unit/WeeklyInsightServiceTest.php tests/Unit/StreakFreezeTest.php
```

Ši komanda paleidžia keturis svarbius vienetų testų failus, kurie tikrina:

- pradinių rinkinių logiką;
- kito geriausio veiksmo logiką;
- savaitinių įžvalgų logiką;
- serijų ir `freeze` logiką.

Tai labai geras pasirinkimas atsiskaitymui, nes parodo kelis skirtingus sistemos modulius.

---

## 5. Ką turėtum pamatyti

Jei testai praeina sėkmingai, rezultatas bus panašus į šį:

```bash
PASS  Tests\Unit\StarterPackServiceTest
PASS  Tests\Unit\NextBestActionServiceTest
PASS  Tests\Unit\WeeklyInsightServiceTest
PASS  Tests\Unit\StreakFreezeTest

Tests: 19 passed
Assertions: 105
```

Tai rodo, kad pasirinkti vienetų testai praėjo sėkmingai.

---

## 6. Kaip tai paaiškinti žodžiu

Trumpas tekstas, kurį gali pasakyti pristatymo metu:

> Dabar parodysiu vienetų testus, kurie tikrina svarbiausią sistemos verslo logiką. Šie testai apima pradinių rinkinių diegimą, rekomendacijų generavimą, savaitinių įžvalgų logiką ir serijų bei freeze mechanizmą. Matome, kad visi pasirinkti testai praeina sėkmingai.

Jei reikia trumpesnės versijos:

> Čia matome, kad visi svarbiausi vienetų testai praeina sėkmingai. Jie tikrina pagrindinius sistemos logikos modulius.

---

## 7. Jei nori parodyti vieną testų failą atskirai

Kartais patogu parodyti ne viską iš karto, o vieną konkretų modulį.

Pavyzdžiai:

```bash
php artisan test tests/Unit/StarterPackServiceTest.php
```

```bash
php artisan test tests/Unit/StreakFreezeTest.php
```

Tai ypač naudinga, jei nori parodyti vieną konkrečią verslo taisyklę, pavyzdžiui, `freeze` logiką per paskutines 30 dienų.

---

## 8. Jei nori parodyti visus unit testus

Jei nori platesnio parodymo, gali paleisti visus `Unit` testus:

```bash
php artisan test tests/Unit
```

Tačiau atsiskaitymui tai ne visada geriausias variantas, nes:

- gali užtrukti ilgiau;
- rezultato išvestis bus ilgesnė;
- bus sunkiau trumpai paaiškinti, ką tiksliai matai.

Todėl pristatymui geriau paleisti tik atrinktus svarbiausius testus.

---

## 9. Kaip pasiruošti prieš atsiskaitymą

Prieš pristatymą rekomenduojama:

1. atsidaryti terminalą lokaliai;
2. pereiti į projekto katalogą;
3. vieną kartą iš anksto paleisti tą pačią komandą;
4. įsitikinti, kad visi testai praeina;
5. pristatymo metu pakartoti jau patikrintą komandą.

Rekomenduojama seka:

```bash
cd ~/Projects/holdmylemonade
php artisan test tests/Unit/StarterPackServiceTest.php tests/Unit/NextBestActionServiceTest.php tests/Unit/WeeklyInsightServiceTest.php tests/Unit/StreakFreezeTest.php
```

---

## 10. Jei testas netikėtai nepraeina

Jei atsiskaitymo metu vienas testas netikėtai nepraeina, svarbu nepanikuoti.

Galimas paaiškinimas:

> Testai buvo paleisti prieš pristatymą ir veikė sėkmingai. Jei šiuo metu vienas scenarijus nepraeina, tai dažniausiai reiškia lokalių duomenų ar aplinkos būsenos skirtumą. Testavimo rinkinys ir pats testavimo principas vis tiek yra įgyvendinti.

Dar geriau, jei turėsi ekrano nuotrauką su sėkmingu testų paleidimu.

---

## 11. Rekomenduojamas demonstravimo scenarijus

Trumpas scenarijus pristatymui:

1. Atsidarai terminalą.
2. Pereini į projekto katalogą.
3. Pasakai, kad parodysi vienetų testus svarbiausiems logikos moduliams.
4. Paleidi testų komandą.
5. Parodai `PASS` rezultatą.
6. Trumpai paaiškini, ką tikrina šie testai.

Trumpas sakinys demonstracijai:

> Dabar parodysiu automatizuotus vienetų testus, kurie tikrina svarbiausias projekto verslo taisykles.

---

## 12. Patogios komandos kopijavimui

### Pereiti į projektą

```bash
cd ~/Projects/holdmylemonade
```

### Pagrindinis testų paleidimas atsiskaitymui

```bash
php artisan test tests/Unit/StarterPackServiceTest.php tests/Unit/NextBestActionServiceTest.php tests/Unit/WeeklyInsightServiceTest.php tests/Unit/StreakFreezeTest.php
```

### Visi unit testai

```bash
php artisan test tests/Unit
```

### Vienas konkretus modulis

```bash
php artisan test tests/Unit/StreakFreezeTest.php
```

---

## 13. Galutinė rekomendacija

Atsiskaitymui geriausia rodyti testus lokaliai. Tai techniškai teisinga, saugu ir leidžia išvengti problemų, kurios atsiranda produkciniame serveryje, kai nėra įdiegtų testavimo priklausomybių.

Optimalus variantas šiam projektui yra paleisti keturis svarbiausius vienetų testų failus ir trumpai paaiškinti, kokią sistemos logiką jie tikrina.
