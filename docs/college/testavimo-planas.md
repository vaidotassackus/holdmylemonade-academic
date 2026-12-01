# TESTAVIMO PLANAS
## Šeimos tikslų ir apdovanojimų valdymo sistemai

**Studentas:** Vardas Pavardė  
**Grupė:** Įrašyti grupę  
**Dalykas:** Programų sistemų testavimas  
**Data:** 2026

---

## 1. Įvadas

Šiame dokumente aprašomas šeimos tikslų ir apdovanojimų valdymo sistemos testavimo planas. Sistema skirta šeimoms, kurios nori struktūruotai valdyti vaikų užduotis, motyvaciją, pažangą ir apdovanojimus. Sistemoje tėvai gali kurti vaikams tikslus bei apdovanojimus, o vaikai gali matyti savo užduotis, atlikti jas, kaupti virtualią valiutą ir išsipirkti prizus.

Testavimo planas parengtas siekiant įvertinti, ar sistema veikia pagal numatytus funkcinius ir nefunkcinius reikalavimus, ar svarbiausios verslo taisyklės įgyvendintos teisingai, ir ar naudotojams pateikiama stabili bei patikima programinė įranga.

Šis planas apima tiek rankinį, tiek automatizuotą testavimą. Didelis dėmesys skiriamas vienetų testams, nes būtent jie leidžia patikrinti svarbiausią verslo logiką izoliuotai nuo vartotojo sąsajos. Taip pat plane aptariami funkciniai scenarijai, integraciniai patikrinimai ir bendri sistemos kokybės vertinimo kriterijai.

## 2. Testuojamos sistemos paskirtis

Kuriama sistema yra internetinė šeimos organizavimo ir vaikų motyvavimo platforma. Pagrindinė jos paskirtis yra padėti tėvams aiškiai paskirstyti vaikams užduotis, apibrėžti tikslus, susieti juos su apdovanojimais ir sekti pažangą ilgalaikėje perspektyvoje.

Sistemos naudotojai yra dviejų tipų:

- `Tėvas / mama`
- `Vaikas`

Tėvai sistemoje gali:

- kurti tikslus;
- redaguoti ir tvirtinti tikslus;
- kurti apdovanojimus;
- tvirtinti vaikų pasiūlytus apdovanojimus;
- stebėti pažangą;
- valdyti šeimos narius.

Vaikai sistemoje gali:

- matyti jiems priskirtus tikslus;
- žymėti tikslus kaip atliktus;
- kaupti virtualią valiutą `Lemo`;
- siūlyti naujus tikslus ar apdovanojimus;
- išsipirkti prizus;
- stebėti savo serijas (`streaks`) ir pažangą.

Sistema realizuota naudojant `Laravel` karkasą serverio daliai bei `Vue.js` su `Inertia.js` vartotojo sąsajai. Duomenys saugomi reliacinėje duomenų bazėje. Testavimui naudojamas `PHPUnit`.

## 3. Testavimo tikslas

Pagrindinis testavimo tikslas yra įsitikinti, kad sistema veikia stabiliai, atitinka numatytą paskirtį ir teisingai įgyvendina svarbiausias verslo taisykles.

Konkretūs testavimo tikslai:

- patikrinti, ar tėvų ir vaikų rolės veikia pagal numatytas teises;
- patikrinti, ar tikslų kūrimas, redagavimas ir vykdymas veikia teisingai;
- patikrinti, ar apdovanojimų kūrimo ir išpirkimo logika veikia be klaidų;
- įsitikinti, kad pažangos ir serijų skaičiavimo logika veikia korektiškai;
- patikrinti, ar sistema generuoja teisingus pasiūlymus ir įžvalgas;
- įvertinti, ar naudotojas negauna klaidingų rezultatų ribiniais atvejais;
- sumažinti regresijų tikimybę ateityje.

## 4. Testavimo apimtis

Šiame testavimo plane testuojami šie sistemos moduliai:

- naudotojų ir rolių logika;
- tikslų valdymo logika;
- apdovanojimų valdymo logika;
- pažangos ir serijų skaičiavimas;
- rekomendacijų ir veiksmų pasiūlymų generavimas;
- savaitinių įžvalgų generavimas;
- pradinių rinkinių (`starter packs`) diegimo logika.

Didžiausias dėmesys skiriamas verslo logikos sluoksniui, nes šiame sluoksnyje priimami pagrindiniai sistemos sprendimai. Vartotojo sąsaja yra svarbi, tačiau šiame darbe prioritetas skiriamas logikos patikimumui ir vienetų testams.

Į testavimo apimtį įtraukiami:

- teisingo elgesio scenarijai;
- neigiami scenarijai;
- ribiniai scenarijai;
- free ir premium funkcionalumo skirtumai.

Į testavimo apimtį neįtraukiami:

- pilnas našumo testavimas;
- saugumo auditas profesionaliu lygiu;
- apkrovos testavimas su dideliu naudotojų skaičiumi;
- mobiliųjų aplikacijų natyvinio sluoksnio testavimas.

## 5. Testavimo objektai

Testavimo objektai šiame darbe yra konkretūs sistemos moduliai ir jų verslo logika.

### 5.1. Tikslų modulis
Tikslų modulis leidžia kurti, redaguoti, vykdyti ir tvirtinti tikslus. Tai vienas svarbiausių sistemos komponentų, nes jis tiesiogiai susijęs su vaikų pažanga ir motyvacija.

### 5.2. Apdovanojimų modulis
Apdovanojimų modulis leidžia kurti prizus, siūlyti naujus apdovanojimus ir juos išsipirkti už sukauptą virtualią valiutą.

### 5.3. Serijų modulis
Serijų modulis skaičiuoja, kiek dienų iš eilės vaikas buvo aktyvus. Ši logika svarbi motyvacijai ir turi papildomą `freeze` mechanizmą, leidžiantį apsaugoti seriją nuo nutrūkimo.

### 5.4. Pradinių rinkinių modulis
Pradiniai rinkiniai leidžia šeimai vienu veiksmu susikurti iš anksto paruoštus tikslų ir apdovanojimų rinkinius. Tai svarbu greitam sistemos įsisavinimui.

### 5.5. Rekomendacijų ir įžvalgų modulis
Sistema generuoja „ką daryti toliau“ rekomendacijas bei savaitines įžvalgas. Ši logika svarbi tam, kad naudotojas gautų aiškius veiksmų pasiūlymus, o ne tik matytų duomenis.

## 6. Testavimo aplinka

Testavimas buvo atliekamas lokalioje kūrimo aplinkoje.

Naudota aplinka:

- programavimo kalba: `PHP`
- karkasas: `Laravel`
- frontend technologijos: `Vue.js`, `Inertia.js`
- duomenų bazė: `MySQL` arba testinė SQLite aplinka
- testavimo karkasas: `PHPUnit`
- priklausomybių valdymas: `Composer`
- frontend build įrankis: `Vite`

Testai paleidžiami naudojant komandą:

```bash
php artisan test
```

Atskiri vienetų testai gali būti paleidžiami nurodant konkretų failą arba jų grupę.

Testavimo metu naudojama izoliuota testinė aplinka, kad testai neveiktų produkcinių duomenų ir nesukeltų šalutinių efektų realiems naudotojams.

## 7. Testavimo strategija

Testavimo strategija šiame projekte remiasi mišriu požiūriu:

- vienetų testavimu;
- funkciniu testavimu;
- rankiniu vartotojo scenarijų tikrinimu;
- regresiniu testavimu po pakeitimų.

Pagrindinis prioritetas teikiamas vienetų testams, nes jie leidžia anksti aptikti verslo logikos klaidas. Kadangi sistema turi nemažai taisyklių, susijusių su naudotojų rolėmis, apdovanojimų prieinamumu, serijų skaičiavimu ir rekomendacijų generavimu, vienetų testai yra tinkamiausias būdas užtikrinti jų stabilumą.

Funkcinis testavimas taikomas patikrinti, ar naudotojo požiūriu sistema veikia taip, kaip tikimasi. Rankiniai testai reikalingi todėl, kad ne visus scenarijus patogu ar prasminga automatizuoti, ypač tuos, kurie susiję su bendru vartotojo srautu.

Regresinis testavimas atliekamas po svarbesnių pakeitimų, kad būtų įsitikinta, jog naujas funkcionalumas nesugadino jau veikiančių modulių.

## 8. Testavimo tipai

### 8.1. Vienetų testavimas
Vienetų testavimo metu tikrinami atskiri sistemos logikos vienetai, nepriklausomai nuo vartotojo sąsajos. Šis testavimo tipas leidžia tiksliai patikrinti, ar konkretus metodas ar servisas grąžina teisingą rezultatą.

Vienetų testai šiame projekte taikomi:

- serijų logikai;
- pradinių rinkinių diegimo logikai;
- veiksmų pasiūlymų logikai;
- savaitinių įžvalgų logikai;
- papildomai kitoms anksčiau projekte testuotoms sritims.

### 8.2. Funkcinis testavimas
Funkcinio testavimo metu tikrinama, ar sistema atlieka tai, ką turi atlikti naudotojo požiūriu. Pavyzdžiui, ar tėvas gali sukurti tikslą, ar vaikas gali pažymėti jį atliktu, ar prizas tampa išperkamas.

### 8.3. Integracinis testavimas
Integracinio testavimo metu tikrinama, kaip tarpusavyje sąveikauja atskiri moduliai. Pavyzdžiui, ar tikslų įvykdymas teisingai paveikia `Lemo` balansą, ar šis balansas savo ruožtu leidžia išsipirkti apdovanojimą.

### 8.4. Regresinis testavimas
Regresinis testavimas taikomas po pakeitimų, kad būtų užtikrinta, jog anksčiau veikę scenarijai vis dar veikia. Tai ypač svarbu, kai keičiamas verslo taisyklių sluoksnis.

### 8.5. Rankinis testavimas
Rankinis testavimas naudojamas bendriems vartotojo scenarijams patikrinti. Šis metodas leidžia įvertinti ne tik logiką, bet ir naudojimo patogumą bei aiškumą.

## 9. Testavimo scenarijai

Toliau pateikiami svarbiausi planuojami ir įgyvendinti testavimo scenarijai.

### 9.1. Tikslų scenarijai
- Tėvas sukuria vaikui tikslą.
- Vaikas mato jam priskirtą tikslą.
- Vaikas pažymi tikslą kaip atliktą.
- Tėvas mato laukiančius patvirtinimo tikslus.
- Tėvas patvirtina tikslą.
- Sistema korektiškai atnaujina pažangą.

### 9.2. Apdovanojimų scenarijai
- Tėvas sukuria apdovanojimą.
- Vaikas mato apdovanojimą parduotuvėje.
- Vaikas sukaupia pakankamai `Lemo`.
- Vaikas inicijuoja apdovanojimo išpirkimą.
- Tėvas mato laukiančius patvirtinimo apdovanojimus.
- Tėvas patvirtina arba atmeta prašymą.

### 9.3. Serijų scenarijai
- Vaiko atlikti veiksmai kuria nuoseklią seriją.
- Serija ilgėja, kai veiklos atliekamos kasdien.
- Serija nutrūksta, jei praleidžiama diena.
- `Freeze` apsaugo seriją nuo nutrūkimo.
- `Freeze` limitas taikomas pagal paskutinių 30 dienų taisyklę.

### 9.4. Pradinių rinkinių scenarijai
- Tėvas mato galimus pradinius rinkinius.
- Įdiegus rinkinį sukuriami tikslai visiems vaikams.
- Įdiegus rinkinį sukuriami apdovanojimai.
- Klaidingas rinkinio identifikatorius nesukelia neteisingų įrašų.

### 9.5. Rekomendacijų scenarijai
- Jei šeimoje yra laukiančių patvirtinimų, sistema pirmiausia siūlo juos peržiūrėti.
- Jei po pirmos sėkmės trūksta aktyvių tikslų, siūloma sukurti lengvą tikslą.
- Jei vaikas turi pakankamai valiutos, siūloma išsipirkti apdovanojimą.

### 9.6. Savaitinių įžvalgų scenarijai
- Jei šeimoje susikaupė daug laukiančių veiksmų, rodoma `approval bottleneck` įžvalga.
- Jei tikslai vykdomi gerai, bet atlygiai atsilieka, rodoma `reward gap` įžvalga.
- Jei aktyvumas mažas, rodoma `low momentum` įžvalga.

## 10. Vienetų testų planas

Projektui parengtas vienetų testų rinkinys, apimantis daugiau nei minimalius reikalavimus vienam studentui. Testų tikslas yra užtikrinti, kad svarbiausia logika veiktų korektiškai ir nebūtų pažeidžiama atliekant ateities pakeitimus.

### 10.1. Testuojami moduliai
Vienetų testai apima šiuos modulius:

- `StreakService`
- `StarterPackService`
- `NextBestActionService`
- `WeeklyInsightService`
- kiti projekte jau esantys loginiai komponentai

### 10.2. Vienetų testų paskirtis
Vienetų testai tikrina:

- ar metodai grąžina teisingus rezultatus;
- ar verslo taisyklės taikomos teisinga tvarka;
- ar kraštiniai atvejai nesugadina logikos;
- ar free ir premium funkcionalumas išsiskiria teisingai.

### 10.3. Pavyzdiniai vienetų testai
Šiame projekte taikomi tokie vienetų testų pavyzdžiai:

- patikrinama, ar pradinis rinkinys sukuria tikslus visiems šeimos vaikams;
- patikrinama, ar nežinomas rinkinio identifikatorius yra atmetamas;
- patikrinama, ar sistema pirmiausia siūlo peržiūrėti laukiančius apdovanojimus;
- patikrinama, ar po pirmos sėkmės siūlomas naujas lengvas tikslas;
- patikrinama, ar savaitinė įžvalga `reward gap` sugeneruojama tinkamomis sąlygomis;
- patikrinama, ar `freeze` limitas skaičiuojamas pagal paskutinių 30 dienų taisyklę.

### 10.4. Vienetų testavimo nauda
Vienetų testai leidžia greitai aptikti logikos regresijas. Kadangi sistema remiasi taisyklėmis, o ne vien statiniais puslapiais, logikos sluoksnio testavimas yra vienas svarbiausių kokybės užtikrinimo aspektų.

## 11. Testų vykdymo kriterijai

Testavimo pradžios kriterijai:

- projektas sukompiliuotas be kritinių klaidų;
- testinė aplinka paruošta;
- duomenų bazės migracijos įvykdytos;
- pagrindiniai testavimo objektai įgyvendinti.

Testavimo pabaigos kriterijai:

- įvykdyti suplanuoti vienetų testai;
- kritinės ir aukšto prioriteto klaidos ištaisytos;
- svarbiausi funkciniai scenarijai patikrinti rankiniu būdu;
- sistema atitinka bazinius priėmimo kriterijus.

## 12. Klaidos ir jų prioritetai

Testavimo metu rastos klaidos skirstomos pagal svarbą.

### Kritinė klaida
Klaida, dėl kurios sistema negali atlikti pagrindinės funkcijos, pavyzdžiui, neįmanoma sukurti tikslo ar apdovanojimo.

### Aukšto prioriteto klaida
Klaida, kuri leidžia naudotis sistema tik iš dalies, bet daro stiprią neigiamą įtaką naudotojo darbui.

### Vidutinio prioriteto klaida
Klaida, kuri netrukdo pagrindinėms funkcijoms, tačiau gali klaidinti naudotoją ar bloginti naudojimo patirtį.

### Žemo prioriteto klaida
Smulkūs neatitikimai, pavyzdžiui, teksto, išdėstymo ar mikro sąveikos netikslumai.

## 13. Rizikos

Testavimo ir sistemos naudojimo metu galima išskirti kelias pagrindines rizikas.

- sudėtingesnė verslo logika gali turėti ribinių atvejų, kurie ne iš karto pastebimi;
- rolėmis pagrįstas funkcionalumas gali elgtis skirtingai skirtingose situacijose;
- pakeitus vieną logikos dalį, gali būti netyčia sugadinta kita dalis;
- jei nepakankamai testuojami duomenų kraštiniai atvejai, gali atsirasti klaidingi sprendimai rekomendacijų ar serijų moduliuose;
- vartotojo sąsaja gali rodyti bendrą klaidą net tada, kai tikroji priežastis slypi kitame sluoksnyje.

Šioms rizikoms mažinti taikomi vienetų testai, rankiniai scenarijai ir regresinis tikrinimas.

## 14. Laukiami rezultatai

Po testavimo tikimasi gauti šiuos rezultatus:

- sistema teisingai vykdo pagrindines šeimos tikslų ir apdovanojimų valdymo funkcijas;
- pagrindinės verslo taisyklės yra stabilios;
- serijų ir `freeze` logika veikia korektiškai;
- pradiniai rinkiniai diegiami teisingai;
- rekomendacijų ir savaitinių įžvalgų logika pateikia pagrįstus rezultatus;
- sukurta pakankama testų bazė tolesniam projekto vystymui.

## 15. Išvados

Parengtas testavimo planas apima svarbiausius kuriamos šeimos tikslų ir apdovanojimų valdymo sistemos kokybės užtikrinimo aspektus. Didžiausias dėmesys skiriamas verslo logikos patikimumui, nes būtent ši logika lemia, ar sistema priims teisingus sprendimus ir pateiks naudotojui laukiamą rezultatą.

Šiame projekte pasirinktas mišrus testavimo metodas, jungiantis vienetų testus, funkcinius scenarijus ir rankinį patikrinimą. Toks sprendimas leidžia ne tik patikrinti atskirus logikos vienetus, bet ir įsitikinti, kad visa sistema veikia kaip vientisas produktas.

Vienetų testai leidžia užtikrinti, kad svarbiausi moduliai, tokie kaip serijų, rekomendacijų, pradinių rinkinių ir savaitinių įžvalgų logika, veiktų stabiliai ir būtų apsaugoti nuo regresijų. Tuo tarpu funkcinis ir rankinis testavimas padeda įvertinti sistemą iš realaus naudotojo perspektyvos.

Apibendrinant galima teigti, kad suplanuotas testavimas sudaro pakankamą pagrindą kokybiškam sistemos veikimui įvertinti ir yra tinkamas šio projekto apimčiai bei studijų darbo reikalavimams.
