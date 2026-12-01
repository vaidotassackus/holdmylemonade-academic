# AI Weekly Planner darbo Word struktūra

Šis failas skirtas tam, kad iš Markdown būtų lengviau pasidaryti normalų 10 puslapių Word dokumentą be perteklinio teksto. Idėja tokia: pagrindinis tekstas lieka [ai-weekly-planner-dokumentacija.md](ai-weekly-planner-dokumentacija.md), o čia yra konkretus išdėstymo planas.

## Siūlomas formatas

- Šriftas: `Times New Roman` arba `Calibri`
- Dydis: `12 pt`
- Eilučių tarpas: `1.5`
- Paraštės: standartinės Word paraštės
- Lygiavimas: pagal abu kraštus
- Antraštės numeruojamos

Su tokiu formatu 10 puslapių pasiekti yra normalu, jei pridėsi:

- titulinį;
- turinį;
- 2-3 screenshotus;
- 1 lentelę;
- 2 formules;
- 1 trumpą pseudokodo bloką.

## Puslapių planas

### 1 puslapis: titulinis

Įdėk:

- universiteto pavadinimą;
- fakultetą ar studijų programą;
- darbo pavadinimą;
- savo vardą ir pavardę;
- grupę;
- dėstytoją;
- miestą ir metus.

Šitame puslapyje daug teksto nereikia.

### 2 puslapis: turinys

Word automatinis turinys.

Jei reikia, po turinio galima palikti kelias tuščias eilutes ir trumpą santrauką pradėti jau tame pačiame puslapyje.

### 3 puslapis: santrauka ir įvadas

Imk iš dokumentacijos:

- `Santrauka`
- `1. Įvadas`

Jei trūksta vietos, gale pridėk 3-4 sakinius apie tai, kodėl tema aktuali šeimos motyvacijos sistemose.

### 4 puslapis: darbo tikslas, uždaviniai ir aplinka

Imk iš dokumentacijos:

- `2. Darbo tikslas ir uždaviniai`
- `3. Pasirinkta reali aplinka`

Čia gerai įdėti pirmą screenshotą:

- AI Planner puslapio viršus;
- arba bendras vaizdas su sugeneruotais planais.

### 5 puslapis: algoritmo pasirinkimo pagrindimas

Imk iš dokumentacijos:

- `4. Kodėl pasirinktas genetinis algoritmas`
- `5. Naudojami duomenys`

Čia gerai atrodo nedidelė lentelė, pavyzdžiui:

| Metodas | Kodėl netiko / tiko |
| --- | --- |
| Random | Per silpnas, neoptimizuoja viso plano |
| Greedy | Vertina tik lokaliai |
| Genetic | Tinka kelių kriterijų optimizavimui |

### 6 puslapis: vaiko profilis ir kandidatų vertinimas

Imk iš dokumentacijos:

- `6. Vaiko profilio sudarymas`
- `7. Kandidatų vertinimas`

Čia palik `base_score` formulę kaip atskirą bloką.

Jei nori, šalia gali įdėti mažą schemą:

```text
Istorija -> Vaiko profilis -> Kandidatai -> Kandidatų balai
```

### 7 puslapis: algoritmo eiga

Imk iš dokumentacijos:

- `8. Plano reprezentacija ir algoritmo eiga`

Papildomai įdėk pseudokodą arba numeruotą eigą:

1. Įkelti duomenis
2. Sudaryti profilius
3. Įvertinti kandidatus
4. Sugeneruoti populiaciją
5. Vertinti fitness
6. Taikyti kryžminimą ir mutaciją
7. Grąžinti geriausius planus

Šitas puslapis labai gerai užsipildo, jei pseudokodą paliksi atskirame bloke.

### 8 puslapis: fitness funkcija ir baseline

Imk iš dokumentacijos:

- `9. Fitness funkcija`
- `10. Baseline palyginimas`

Čia būtina palikti:

- pagrindinę `score = ...` formulę;
- trumpą lentelę su `random`, `greedy`, `genetic`.

Pvz.:

| Metodas | Esmė |
| --- | --- |
| Random baseline | Atsitiktinai parenka kandidatus |
| Greedy baseline | Parenka top kandidatus kiekvienam vaikui |
| Genetic planner | Optimizuoja visą planą |

### 9 puslapis: integracija ir Apply full plan

Imk iš dokumentacijos:

- `11. Integracija į sistemą`
- `12. Apply full plan funkcija`
- `13. Savarankiškumo pagrindimas`

Čia labai verta įdėti antrą screenshotą:

- plano kortelė su `Apply full plan` mygtuku;
- arba vaizdas po pritaikymo su sukurtais tikslais.

### 10 puslapis: testavimas, analizė ir išvada

Imk iš dokumentacijos:

- `14. Testavimas`
- `15. Stipriosios pusės`
- `16. Silpnosios pusės ir patobulinimai`
- `17. Išvada`

Jei tekstas netelpa:

- stipriąsias ir silpnąsias puses perkelk į trumpą lentelę;
- išvadą laikyk vienu trumpu paragrafu.

## Ką būtinai įdėti, kad darbas neatrodytų per tuščias

- 2 ekrano nuotraukas iš realaus `/parents/ai-planner` puslapio
- 1 formulę kandidatų balui
- 1 formulę fitness funkcijai
- 1 lentelę su baseline metodais
- 1 trumpą pseudokodo bloką

Tokiu atveju net ir ne labai ilgas tekstas atrodys kaip normalus akademinis darbas, o ne pripūsta teksto masė.

## Ko geriau nedaryti

- nerašyti labai ilgų bendrinių pastraipų apie „kas yra DI“;
- neaiškinti per daug Laravel ar Vue pagrindų;
- nekartoti to paties per kelis skyrius;
- nepridėti daug tuščios teorijos, kuri nesusijusi su tavo konkrečiu algoritmu.

## Paprastas praktinis variantas

Jei nori greito ir saugaus varianto, daryk taip:

1. Paimk pagrindinį tekstą iš [ai-weekly-planner-dokumentacija.md](ai-weekly-planner-dokumentacija.md).
2. Word faile uždėk `Times New Roman 12`, `1.5` intervalą.
3. Įdėk titulinį ir turinį.
4. Įdėk 2 screenshotus.
5. Įdėk abi formules ir vieną lentelę.

Su tokiu išdėstymu 10 puslapių pasiekti turėtų būti visai realu, ir dokumentas neatrodys perkrautas.
