<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import SmartGoalGenerator from '@/Components/Articles/SmartGoalGenerator.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const page = usePage()
const seo = computed(() => page.props.seo || {})
const relatedArticles = computed(() => page.props.relatedArticles || [])
const locale = computed(() => seo.value.locale || 'en')

const localizedContent = {
    en: {
        eyebrow: 'Free parent tool',
        title: 'SMART Goal Generator for Kids',
        lead: 'Type one thing your child wants to achieve. The free tool turns it into a clear goal with a measure, deadline, and realistic first reward.',
        whyTitle: 'What makes a good goal for a child?',
        whyBody: 'A useful goal is small enough to begin today, clear enough for a child to understand, and measurable enough to celebrate. The generator uses the SMART framework without making the result sound like office language.',
        examplesTitle: 'SMART goal examples for kids',
        examplesLead: 'The same idea can become a practical goal for home, school, habits, or independence.',
        vagueLabel: 'Vague wish',
        smartLabel: 'SMART version',
        examples: [
            ['Read more', 'Read 10 pages after dinner on five days this week.'],
            ['Get better at math', 'Complete 10 multiplication problems before screen time, four days this week.'],
            ['Keep my room clean', 'Put clothes in the basket and toys in their bins before 7 p.m. each day this week.'],
            ['Help at home', 'Set the dinner table on Monday, Wednesday, and Friday for two weeks.'],
            ['Use less screen time', 'Stop gaming at 7 p.m. on school nights for the next seven days.'],
            ['Practice soccer', 'Practice dribbling for 15 minutes on Tuesday, Thursday, and Saturday this week.'],
        ],
        stepsTitle: 'From wish to family plan in three steps',
        steps: [
            ['1', 'Describe the wish', 'Use the child’s own words. Interest matters more than a perfect sentence.'],
            ['2', 'Create the SMART goal', 'Choose a time frame and generate a specific goal, measure, and first reward.'],
            ['3', 'Save and track it', 'Save the result to Hold My Lemonade so your child can see progress and complete it.'],
        ],
        guideTitle: 'Want the full method?',
        guideBody: 'Read the practical guide to SMART goals by age, then return here to prepare the first goal.',
        guideLink: 'How to set goals for kids with the SMART method',
        guideHref: '/learn/how-to-set-goals-for-kids-smart-method',
        faqTitle: 'SMART goal generator questions',
        faqs: [
            ['What is a SMART goal for kids?', 'A SMART goal is specific, measurable, achievable, relevant to the child, and time-bound. For children, it should also use simple language and a short enough time frame to keep progress visible.'],
            ['What age can children start setting goals?', 'Children can begin with simple one-day or one-week goals around age four or five. Older children can plan steps, track numbers, and work toward longer goals.'],
            ['Should children get a reward for every goal?', 'No. A small reward can help a new or difficult behavior get started, but praise, choice, family time, and visible progress can be enough. Baseline family responsibilities do not always need rewards.'],
            ['Is this SMART goal generator free?', 'Yes. You can generate goals for free. If you choose to save and track a goal with your family, the tool will take you to the Hold My Lemonade setup flow.'],
        ],
        relatedTitle: 'More goal-setting guides',
    },
    lt: {
        eyebrow: 'Nemokamas įrankis tėvams',
        title: 'SMART tikslų generatorius vaikams',
        lead: 'Įrašykite vieną dalyką, kurį vaikas nori pasiekti. Įrankis pavers norą aiškiu tikslu su matavimo būdu, terminu ir realistišku pirmu atlygiu.',
        whyTitle: 'Koks tikslas vaikui yra geras?',
        whyBody: 'Geras tikslas yra pakankamai mažas, kad būtų galima pradėti šiandien, pakankamai aiškus vaikui ir pamatuojamas, kad pasiekimą būtų galima švęsti. Generatorius naudoja SMART principą be sudėtingos suaugusiųjų kalbos.',
        examplesTitle: 'SMART tikslų vaikams pavyzdžiai',
        examplesLead: 'Tą patį norą galima paversti praktišku tikslu namams, mokyklai, įpročiams ar savarankiškumui.',
        vagueLabel: 'Neaiškus noras',
        smartLabel: 'SMART versija',
        examples: [
            ['Daugiau skaityti', 'Šią savaitę penkias dienas po vakarienės perskaityti po 10 puslapių.'],
            ['Geriau mokėti matematiką', 'Šią savaitę keturias dienas prieš ekranų laiką išspręsti po 10 daugybos uždavinių.'],
            ['Tvarkingas kambarys', 'Šią savaitę kasdien iki 19 val. sudėti drabužius į krepšį, o žaislus į dėžes.'],
            ['Padėti namuose', 'Dvi savaites pirmadienį, trečiadienį ir penktadienį padengti vakarienės stalą.'],
            ['Mažiau ekranų', 'Artimiausias septynias dienas darbo dienomis baigti žaisti 19 val.'],
            ['Treniruotis futbolą', 'Šią savaitę antradienį, ketvirtadienį ir šeštadienį po 15 min. treniruoti kamuolio varymą.'],
        ],
        stepsTitle: 'Nuo noro iki šeimos plano per tris žingsnius',
        steps: [
            ['1', 'Aprašykite norą', 'Naudokite paties vaiko žodžius. Jo susidomėjimas svarbiau už tobulą sakinį.'],
            ['2', 'Sukurkite SMART tikslą', 'Pasirinkite laikotarpį ir gaukite konkretų tikslą, matavimo būdą bei pirmą atlygį.'],
            ['3', 'Išsaugokite ir sekite', 'Išsaugokite rezultatą Hold My Lemonade, kad vaikas matytų progresą ir galėtų tikslą įvykdyti.'],
        ],
        guideTitle: 'Norite suprasti visą metodą?',
        guideBody: 'Perskaitykite praktinį SMART tikslų gidą pagal vaiko amžių, tada grįžkite paruošti pirmo tikslo.',
        guideLink: 'Kaip kelti tikslus vaikams taikant SMART metodą',
        guideHref: '/lt/straipsniai/kaip-kelti-tikslus-vaikams-smart-metodas',
        faqTitle: 'Klausimai apie SMART tikslų generatorių',
        faqs: [
            ['Kas yra SMART tikslas vaikui?', 'SMART tikslas yra konkretus, pamatuojamas, pasiekiamas, prasmingas vaikui ir apibrėžtas laike. Vaikams jis taip pat turi būti parašytas paprastai ir turėti pakankamai trumpą laikotarpį.'],
            ['Nuo kokio amžiaus vaikas gali pradėti kelti tikslus?', 'Paprastus vienos dienos ar savaitės tikslus galima pradėti kelti maždaug nuo ketverių ar penkerių metų. Vyresni vaikai jau gali planuoti žingsnius ir sekti skaičius.'],
            ['Ar už kiekvieną tikslą reikia duoti atlygį?', 'Ne. Mažas atlygis gali padėti pradėti naują ar sunkų veiksmą, tačiau dažnai užtenka pagyrimo, pasirinkimo, šeimos laiko ir matomo progreso.'],
            ['Ar SMART tikslų generatorius nemokamas?', 'Taip. Tikslus galite generuoti nemokamai. Jei norėsite tikslą išsaugoti ir sekti su šeima, įrankis nukreips į Hold My Lemonade pradžios vedlį.'],
        ],
        relatedTitle: 'Daugiau gidų apie tikslų kėlimą',
    },
    de: {
        eyebrow: 'Kostenloses Eltern-Tool',
        title: 'SMART-Ziele-Generator für Kinder',
        lead: 'Gebt ein, was euer Kind erreichen möchte. Das Tool macht daraus ein klares Ziel mit Messgröße, Frist und einer realistischen ersten Belohnung.',
        whyTitle: 'Was macht ein gutes Ziel für ein Kind aus?',
        whyBody: 'Ein gutes Ziel ist klein genug, um heute anzufangen, klar genug für ein Kind und messbar genug, um den Erfolg zu feiern. Der Generator nutzt SMART, ohne nach Bürosprache zu klingen.',
        examplesTitle: 'SMART-Ziele für Kinder: Beispiele',
        examplesLead: 'Derselbe Wunsch kann zu einem praktischen Ziel für Zuhause, Schule, Gewohnheiten oder Selbstständigkeit werden.',
        vagueLabel: 'Vager Wunsch',
        smartLabel: 'SMART-Version',
        examples: [
            ['Mehr lesen', 'Diese Woche an fünf Tagen nach dem Abendessen 10 Seiten lesen.'],
            ['Besser in Mathe werden', 'Diese Woche an vier Tagen vor der Bildschirmzeit 10 Malaufgaben lösen.'],
            ['Mein Zimmer sauber halten', 'Diese Woche jeden Tag bis 19 Uhr Kleidung in den Korb und Spielzeug in die Kisten räumen.'],
            ['Zu Hause helfen', 'Zwei Wochen lang montags, mittwochs und freitags den Esstisch decken.'],
            ['Weniger Bildschirmzeit', 'An den nächsten sieben Schultagen um 19 Uhr mit dem Spielen aufhören.'],
            ['Fußball üben', 'Diese Woche Dienstag, Donnerstag und Samstag jeweils 15 Minuten dribbeln üben.'],
        ],
        stepsTitle: 'Vom Wunsch zum Familienplan in drei Schritten',
        steps: [
            ['1', 'Wunsch beschreiben', 'Nutzt die Worte des Kindes. Echtes Interesse ist wichtiger als ein perfekter Satz.'],
            ['2', 'SMART-Ziel erstellen', 'Wählt einen Zeitraum und erhaltet Ziel, Messgröße und erste Belohnung.'],
            ['3', 'Speichern und verfolgen', 'Speichert das Ergebnis in Hold My Lemonade, damit euer Kind den Fortschritt sieht.'],
        ],
        guideTitle: 'Ihr möchtet die ganze Methode verstehen?',
        guideBody: 'Lest den praktischen SMART-Leitfaden nach Alter und kehrt dann zurück, um das erste Ziel vorzubereiten.',
        guideLink: 'Ziele für Kinder mit der SMART-Methode setzen',
        guideHref: '/de/artikel/ziele-setzen-fuer-kinder-smart-methode',
        faqTitle: 'Fragen zum SMART-Ziele-Generator',
        faqs: [
            ['Was ist ein SMART-Ziel für Kinder?', 'Ein SMART-Ziel ist spezifisch, messbar, erreichbar, für das Kind relevant und terminiert. Für Kinder sollte es außerdem einfach formuliert und zeitlich überschaubar sein.'],
            ['Ab welchem Alter können Kinder Ziele setzen?', 'Einfache Tages- oder Wochenziele sind ungefähr ab vier oder fünf Jahren möglich. Ältere Kinder können Schritte planen, Zahlen verfolgen und längerfristige Ziele bearbeiten.'],
            ['Brauchen Kinder für jedes Ziel eine Belohnung?', 'Nein. Eine kleine Belohnung kann bei einem neuen oder schwierigen Verhalten helfen. Oft reichen Lob, Wahlmöglichkeiten, Familienzeit und sichtbarer Fortschritt.'],
            ['Ist der SMART-Ziele-Generator kostenlos?', 'Ja. Ziele können kostenlos erstellt werden. Zum Speichern und Verfolgen mit der Familie führt das Tool in die Einrichtung von Hold My Lemonade.'],
        ],
        relatedTitle: 'Weitere Leitfäden zum Zielsetzen',
    },
}

const content = computed(() => localizedContent[locale.value] || localizedContent.en)

const breadcrumbSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    itemListElement: [
        {
            '@type': 'ListItem',
            position: 1,
            name: 'Hold My Lemonade',
            item: locale.value === 'en'
                ? 'https://holdmylemonade.com/'
                : `https://holdmylemonade.com/${locale.value}`,
        },
        {
            '@type': 'ListItem',
            position: 2,
            name: content.value.title,
            item: seo.value.canonical,
        },
    ],
}))

const webApplicationSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'WebApplication',
    name: content.value.title,
    description: seo.value.metaDescription,
    url: seo.value.canonical,
    applicationCategory: 'EducationalApplication',
    operatingSystem: 'Any',
    browserRequirements: 'Requires JavaScript',
    inLanguage: locale.value === 'lt' ? 'lt-LT' : locale.value === 'de' ? 'de-DE' : 'en-US',
    offers: {
        '@type': 'Offer',
        price: '0',
        priceCurrency: 'USD',
    },
    featureList: [
        'SMART goal generation for kids',
        'Specific and measurable goal plan',
        'Age-friendly time frame',
        'First reward suggestion',
    ],
    publisher: {
        '@type': 'Organization',
        name: 'Hold My Lemonade',
        url: 'https://holdmylemonade.com',
    },
}))

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: content.value.faqs.map(([question, answer]) => ({
        '@type': 'Question',
        name: question,
        acceptedAnswer: {
            '@type': 'Answer',
            text: answer,
        },
    })),
}))
</script>

<template>
    <GuestLayout look="v3" :narrow="false">
        <SeoHead
            :title="seo.metaTitle"
            :description="seo.metaDescription"
            :seo="seo"
        />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webApplicationSchema" />
        <JsonLd :schema="faqSchema" />

        <main class="v3 pb-4">
            <header class="mx-auto flex max-w-4xl flex-col items-center gap-4 text-center">
                <p class="v3-eyebrow m-0">
                    {{ content.eyebrow }}
                </p>
                <h1 class="v3-h1">
                    {{ content.title }}
                </h1>
                <p class="v3-muted lead m-0">
                    {{ content.lead }}
                </p>
            </header>

            <SmartGoalGenerator
                :locale="locale"
                article-slug="smart-goal-generator-tool"
            />

            <section class="mx-auto mt-16 flex max-w-4xl flex-col gap-3">
                <h2 class="v3-h2">
                    {{ content.whyTitle }}
                </h2>
                <p class="v3-muted reading m-0">
                    {{ content.whyBody }}
                </p>
            </section>

            <section class="mx-auto mt-14 flex max-w-5xl flex-col gap-3">
                <h2 class="v3-h2">
                    {{ content.examplesTitle }}
                </h2>
                <p class="v3-muted m-0">
                    {{ content.examplesLead }}
                </p>
                <div class="mt-3 grid gap-4 md:grid-cols-2">
                    <article
                        v-for="([vague, smart], index) in content.examples"
                        :key="index"
                        class="v3-card flex flex-col gap-1 p-5"
                    >
                        <p class="v3-eyebrow m-0">
                            {{ content.vagueLabel }}
                        </p>
                        <p class="v3-muted m-0 line-through">
                            {{ vague }}
                        </p>
                        <p class="v3-eyebrow m-0 pt-3">
                            {{ content.smartLabel }}
                        </p>
                        <p class="v3-label m-0">
                            {{ smart }}
                        </p>
                    </article>
                </div>
            </section>

            <section class="mx-auto mt-14 flex max-w-5xl flex-col gap-3">
                <h2 class="v3-h2">
                    {{ content.stepsTitle }}
                </h2>
                <div class="mt-3 grid gap-4 md:grid-cols-3">
                    <article
                        v-for="([number, title, body]) in content.steps"
                        :key="number"
                        class="v3-card flex flex-col gap-2 p-5"
                    >
                        <span class="step-num v3-num" aria-hidden="true">
                            {{ number }}
                        </span>
                        <h3 class="v3-h3 pt-2">
                            {{ title }}
                        </h3>
                        <p class="v3-muted m-0 text-[15px]">
                            {{ body }}
                        </p>
                    </article>
                </div>
            </section>

            <section class="v3-card mx-auto mt-14 flex max-w-4xl flex-col gap-2 p-6">
                <h2 class="v3-h3">
                    {{ content.guideTitle }}
                </h2>
                <p class="v3-muted m-0 text-[15px]">
                    {{ content.guideBody }}
                </p>
                <Link
                    :href="content.guideHref"
                    class="v3-link self-start text-left"
                >
                    {{ content.guideLink }} <PixelIcon name="next" :size="14" />
                </Link>
            </section>

            <section class="mx-auto mt-14 flex max-w-4xl flex-col gap-3">
                <h2 class="v3-h2">
                    {{ content.faqTitle }}
                </h2>
                <div class="faq-list mt-3">
                    <article
                        v-for="([question, answer], index) in content.faqs"
                        :key="index"
                        class="flex flex-col gap-2 py-5"
                    >
                        <h3 class="v3-h3">
                            {{ question }}
                        </h3>
                        <p class="v3-muted reading m-0">
                            {{ answer }}
                        </p>
                    </article>
                </div>
            </section>

            <section v-if="relatedArticles.length" class="mx-auto mt-14 flex max-w-5xl flex-col gap-3">
                <h2 class="v3-h2">
                    {{ content.relatedTitle }}
                </h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Link
                        v-for="article in relatedArticles"
                        :key="article.url"
                        :href="article.url"
                        class="v3-card card-link flex flex-col overflow-hidden"
                    >
                        <img
                            v-if="article.featured_image"
                            :src="article.featured_image"
                            :alt="article.title"
                            class="aspect-[16/9] w-full object-cover"
                            loading="lazy"
                        />
                        <h3 class="v3-label p-4">
                            {{ article.title }}
                        </h3>
                    </Link>
                </div>
            </section>
        </main>
    </GuestLayout>
</template>

<style scoped>
.lead {
    font-size: 19px;
    line-height: 1.5;
    max-width: 48rem;
}

.reading {
    font-size: 17px;
    line-height: 1.65;
    max-width: 68ch;
}

.step-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 2px solid rgb(var(--v3-text));
    font-size: 15px;
    font-weight: 800;
}

.faq-list > * + * { border-top: 1px solid rgb(var(--v3-line)); }
.faq-list {
    border-top: 1px solid rgb(var(--v3-line));
    border-bottom: 1px solid rgb(var(--v3-line));
}

.card-link {
    color: rgb(var(--v3-text));
    text-decoration: none;
}

.card-link:hover { border-color: rgb(var(--v3-text) / 0.35); }
</style>
