<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { providePageKidTones } from '@/composables/useKidTones'
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'
import axios from 'axios'

const props = defineProps({
    kids: { type: Array, default: () => [] }, // id, name, email, balance
})

/* ---------------- CSRF helpers (tokie pat kaip NewGoalModal) ---------------- */
async function fetchCsrfStrict () {
    await axios.get('/sanctum/csrf-cookie', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    const r = await axios.get('/_csrf-json', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    return r?.data?.token || ''
}
function readXsrfCookie () {
    try {
        const raw = (document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || ''
        return raw ? decodeURIComponent(raw) : ''
    } catch { return '' }
}

const kidTone = providePageKidTones()

/* ---------------- State ---------------- */
const creating = ref(false)
const createErr = ref({ name: '', email: '', general: '' })
const name = ref('')
const email = ref('')

const editingId = ref(null)
const saving = ref(false)
const editErr = ref({ name: '', email: '', password: '', general: '' })
const editName = ref('')
const editEmail = ref('')
const editPassword = ref('')

function fmtLemo (v) {
    const n = Number(v || 0)
    return `${n} Lemo`
}

/* ---------------- Create ---------------- */
async function submitNew () {
    if (creating.value) return
    createErr.value = { name: '', email: '', general: '' }

    if (!name.value.trim() || !email.value.trim()) {
        if (!name.value.trim()) createErr.value.name = 'Įrašyk vardą'
        if (!email.value.trim()) createErr.value.email = 'Įrašyk el. paštą'
        return
    }

    creating.value = true
    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const payload = {
            name: name.value.trim(),
            email: email.value.trim(),
            _token: sessionCsrf,
        }

        await axios.post('/children', payload, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        name.value = ''
        email.value = ''
        await router.reload({ only: ['kids'] })
    } catch (e) {
        const r = e?.response
        const errs = r?.data?.errors || {}
        if (errs.name?.[0]) createErr.value.name = errs.name[0]
        if (errs.email?.[0]) createErr.value.email = errs.email[0]
        if (!errs.name && !errs.email) createErr.value.general = r?.data?.message || 'Nepavyko sukurti vaiko.'
    } finally {
        creating.value = false
    }
}

/* ---------------- Edit ---------------- */
function startEdit (kid) {
    editingId.value = kid.id
    editName.value = kid.name
    editEmail.value = kid.email
    editPassword.value = ''
    editErr.value = { name: '', email: '', password: '', general: '' }
}

function cancelEdit () {
    editingId.value = null
    editName.value = ''
    editEmail.value = ''
    editPassword.value = ''
    editErr.value = { name: '', email: '', password: '', general: '' }
}

async function submitEdit (id) {
    if (saving.value) return
    editErr.value = { name: '', email: '', password: '', general: '' }

    saving.value = true
    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const payload = {
            _method: 'PUT',
            _token: sessionCsrf,
            name: (editName.value || '').trim(),
            email: (editEmail.value || '').trim(),
            ...(editPassword.value ? { password: editPassword.value } : {}),
        }

        await axios.post(`/children/${id}`, payload, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        cancelEdit()
        await router.reload({ only: ['kids'] })
    } catch (e) {
        const r = e?.response
        const errs = r?.data?.errors || {}
        if (errs.name?.[0]) editErr.value.name = errs.name[0]
        if (errs.email?.[0]) editErr.value.email = errs.email[0]
        if (errs.password?.[0]) editErr.value.password = errs.password[0]
        if (!errs.name && !errs.email && !errs.password) editErr.value.general = r?.data?.message || 'Nepavyko atnaujinti.'
    } finally {
        saving.value = false
    }
}

/* ---------------- Delete ---------------- */
const deleting = ref(false)
async function removeKid (id) {
    if (deleting.value) return
    if (!confirm('Ištrinti vaiką?')) return
    deleting.value = true
    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        await axios.post(`/children/${id}`, {
            _method: 'DELETE',
            _token: sessionCsrf,
        }, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        if (editingId.value === id) cancelEdit()
        await router.reload({ only: ['kids'] })
    } catch (e) {
        alert('Nepavyko ištrinti vaiko.')
    } finally {
        deleting.value = false
    }
}
</script>

<template>
    <Head title="Vaikai" />

    <AppLayout look="v3">
        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="`${props.kids.length} vaikai`"
                title="Vaikai"
                description="Sukurkite ir tvarkykite vaikų prisijungimus vienoje vietoje."
            />

            <!-- Naujo vaiko forma -->
            <form class="v3-card flex flex-col gap-4 p-[18px]" @submit.prevent="submitNew">
                <div class="v3-field">
                    <label for="children-new-name">Vardas</label>
                    <input id="children-new-name" v-model="name" type="text" class="v3-input">
                    <span v-if="createErr.name" class="v3-field-error">{{ createErr.name }}</span>
                </div>
                <div class="v3-field">
                    <label for="children-new-email">El. paštas</label>
                    <input id="children-new-email" v-model="email" type="email" class="v3-input">
                    <span v-if="createErr.email" class="v3-field-error">{{ createErr.email }}</span>
                </div>
                <p v-if="createErr.general" class="v3-field-error m-0" role="alert">{{ createErr.general }}</p>
                <div>
                    <button :disabled="creating" class="v3-btn v3-btn-ink">
                        {{ creating ? 'Kuriama…' : 'Sukurti vaiką' }}
                    </button>
                </div>
            </form>

            <!-- Sąrašas -->
            <section class="flex flex-col gap-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="v3-h2">Vaikai</h2>
                    <span class="v3-muted v3-num text-base font-semibold">{{ props.kids.length }}</span>
                </div>

                <div v-if="props.kids.length" class="v3-card flex flex-col">
                    <div
                        v-for="(kid, index) in props.kids"
                        :key="kid.id"
                        class="children-row"
                        :class="{ 'v3-li-top': index > 0 }"
                    >
                        <!-- Rodymas -->
                        <div v-if="editingId !== kid.id" class="flex flex-wrap items-center gap-3">
                            <V3Avatar :name="kid.name || ''" :src="kid.avatar_url || ''" :tone="kidTone(kid)" :size="36" />
                            <div class="min-w-0 flex-1 basis-40">
                                <div class="truncate text-base font-semibold leading-tight">{{ kid.name }}</div>
                                <div class="v3-muted truncate text-[13px]">{{ kid.email }}</div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="v3-pill v3-pastel v3-lemon v3-num">
                                    <LemoIcon /> {{ fmtLemo(kid.balance) }}
                                </span>
                                <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="startEdit(kid)">Redaguoti</button>
                                <button type="button" class="v3-btn v3-btn-line v3-btn-sm v3-danger" @click="removeKid(kid.id)">Ištrinti</button>
                            </div>
                        </div>

                        <!-- Redagavimas -->
                        <div v-else class="flex flex-col gap-4">
                            <div class="children-fields">
                                <div class="v3-field">
                                    <label :for="`children-${kid.id}-name`">Vardas</label>
                                    <input :id="`children-${kid.id}-name`" v-model="editName" type="text" class="v3-input">
                                    <span v-if="editErr.name" class="v3-field-error">{{ editErr.name }}</span>
                                </div>
                                <div class="v3-field">
                                    <label :for="`children-${kid.id}-email`">El. paštas</label>
                                    <input :id="`children-${kid.id}-email`" v-model="editEmail" type="email" class="v3-input">
                                    <span v-if="editErr.email" class="v3-field-error">{{ editErr.email }}</span>
                                </div>
                                <div class="v3-field">
                                    <label :for="`children-${kid.id}-password`">Naujas slaptažodis (nebūtina)</label>
                                    <input :id="`children-${kid.id}-password`" v-model="editPassword" type="password" class="v3-input">
                                    <span v-if="editErr.password" class="v3-field-error">{{ editErr.password }}</span>
                                </div>
                            </div>

                            <p v-if="editErr.general" class="v3-field-error m-0" role="alert">{{ editErr.general }}</p>

                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-ink"
                                    :disabled="saving"
                                    @click="submitEdit(kid.id)"
                                >
                                    {{ saving ? 'Saugoma…' : 'Išsaugoti' }}
                                </button>
                                <button type="button" class="v3-btn v3-btn-line" @click="cancelEdit">Atšaukti</button>
                            </div>
                        </div>
                    </div>
                </div>
                <p v-else class="v3-muted m-0 text-[15px]">Kol kas nėra pridėtų vaikų.</p>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.children-row { padding: 14px 18px; }

.children-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
    gap: 14px;
}
</style>
