<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { toast } from '@/utils/toast'
import { Head, usePage, router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
import axios from 'axios'

/* =========================
   Helpers
   ========================= */
// Saugus route() fallback'as (jei Ziggy dar neįkrautas)
function normalizeRoutePath(value) {
    if (typeof value !== 'string' || !value) return null

    if (typeof window === 'undefined') {
        return value
    }

    try {
        const url = new URL(value, window.location.origin)
        if (url.origin !== window.location.origin) return null
        return `${url.pathname}${url.search}${url.hash}`
    } catch {
        return value.startsWith('/') ? value : null
    }
}

function r(name, params = {}) {
    try {
        if (typeof route === 'function') {
            const resolved = normalizeRoutePath(route(name, params))
            if (resolved) return resolved
        }
    } catch (_) {}
    const map = {
        'family.adults.index'  : '/family/adults',
        'family.adults.store'  : '/family/adults',
        'family.adults.update' : (p) => `/family/adults/${p?.user}`,
        'family.adults.destroy': (p) => `/family/adults/${p?.user}`,
    }
    const v = map[name]
    return typeof v === 'function' ? v(params) : (v || '/')
}

// Užsitikrinam Sanctum XSRF slapuką prieš rašymo užklausas
async function ensureCsrf() {
    try { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }) } catch {}
}

// Normalizuoja serverio grąžintą masyvą (is_primary -> boolean)
function normalizeAdults(list) {
    const arr = Array.isArray(list) ? list : []
    return arr.map(a => ({ ...a, is_primary: !!a.is_primary }))
}

/* =========================
   State
   ========================= */
const page = usePage()
const canManage = computed(() => !!(page.props?.canManage ?? false))

const adults = ref(normalizeAdults(page.props?.adults))

const savingRowId = ref(null)
const inviting = ref(false)
const errorMsg = ref('')

const ROLES = [
    { value: 'father',   label: 'Tėvas' },
    { value: 'mother',   label: 'Mama' },
    { value: 'guardian', label: 'Globėjas' },
    { value: 'other',    label: 'Kita' },
]

// Kvietimo forma
const f = ref({
    name: '',
    email: '',
    role_in_family: 'father',
})

/* =========================
   Actions
   ========================= */
async function inviteAdult() {
    if (!canManage.value) return
    inviting.value = true
    errorMsg.value = ''
    try {
        await ensureCsrf()
        await axios.post(r('family.adults.store'), f.value, { withCredentials: true })
        await router.reload({ only: ['adults', 'canManage'] })
        adults.value = normalizeAdults(page.props?.adults)
        f.value = { name: '', email: '', role_in_family: 'father' }
        toast('Kvietimas išsiųstas')
    } catch (e) {
        errorMsg.value = e?.response?.data?.message ?? 'Nepavyko išsiųsti kvietimo.'
        toast(errorMsg.value, 'error')
    } finally {
        inviting.value = false
    }
}

async function updateAdult(row) {
    if (!canManage.value || !row?.id) return
    savingRowId.value = row.id
    try {
        await ensureCsrf()
        await axios.put(
            r('family.adults.update', { user: row.id }),
            {
                name: row.name,
                email: row.email,
                role_in_family: row.role_in_family,
                is_primary: !!row.is_primary,
            },
            { withCredentials: true }
        )
        toast('Išsaugota')
        await router.reload({ only: ['adults'] })
        adults.value = normalizeAdults(page.props?.adults)
    } catch (e) {
        toast(e?.response?.data?.message ?? 'Nepavyko išsaugoti.', 'error')
    } finally {
        savingRowId.value = null
    }
}

async function removeAdult(row) {
    if (!canManage.value || !row?.id) return
    if (!confirm(`Pašalinti ${row.name}?`)) return
    savingRowId.value = row.id
    try {
        await ensureCsrf()
        await axios.delete(r('family.adults.destroy', { user: row.id }), { withCredentials: true })
        toast('Pašalinta')
        adults.value = adults.value.filter(a => a.id !== row.id) // lokaliai ištrinam eilutę
    } catch (e) {
        toast(e?.response?.data?.message ?? 'Nepavyko pašalinti.', 'error')
    } finally {
        savingRowId.value = null
    }
}
</script>

<template>
    <Head title="Šeimos suaugusieji" />
    <AppLayout look="v3">
        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="`${adults.length} suaugusieji`"
                title="Šeimos suaugusieji"
                description="Valdykite tėvus, globėjus ir kitus suaugusiuosius."
            />

            <!-- Kvietimo korta -->
            <section v-if="canManage" class="v3-card flex flex-col gap-4 p-[18px]">
                <h2 class="v3-h3">Pakviesti suaugusį šeimos narį</h2>

                <div class="adults-fields">
                    <div class="v3-field">
                        <label for="adults-invite-name">Vardas</label>
                        <input id="adults-invite-name" v-model="f.name" type="text" class="v3-input">
                    </div>
                    <div class="v3-field">
                        <label for="adults-invite-email">El. paštas</label>
                        <input id="adults-invite-email" v-model="f.email" type="email" class="v3-input">
                    </div>
                    <div class="v3-field">
                        <label for="adults-invite-role">Šeimos rolė</label>
                        <select id="adults-invite-role" v-model="f.role_in_family" class="v3-input">
                            <option v-for="r in ROLES" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        class="v3-btn v3-btn-ink"
                        :disabled="inviting"
                        :aria-busy="inviting ? 'true' : undefined"
                        @click="inviteAdult"
                    >
                        <span v-if="inviting">Siunčiama…</span>
                        <span v-else>Siųsti kvietimą</span>
                    </button>
                    <p v-if="errorMsg" class="v3-field-error m-0" role="alert">{{ errorMsg }}</p>
                </div>
            </section>

            <!-- Sąrašas: kiekviena eilutė redaguojama vietoje -->
            <section class="v3-card flex flex-col">
                <div
                    v-for="(row, index) in adults"
                    :key="row.id"
                    class="adults-row flex flex-col gap-3"
                    :class="{ 'v3-li-top': index > 0 }"
                >
                    <div class="flex items-center gap-3">
                        <V3Avatar :name="row.name || ''" :src="row.avatar_url || ''" tone="lemon" :size="36" />
                        <span class="min-w-0 flex-1 break-words text-base font-semibold leading-tight">{{ row.name }}</span>
                        <span v-if="row.is_primary" class="v3-pill v3-pastel v3-lemon">Primary</span>
                    </div>

                    <div class="adults-fields">
                        <div class="v3-field">
                            <label :for="`adults-${row.id}-name`">Vardas</label>
                            <input
                                :id="`adults-${row.id}-name`"
                                v-model="row.name"
                                type="text"
                                class="v3-input"
                                :disabled="!canManage || savingRowId===row.id"
                            >
                        </div>
                        <div class="v3-field">
                            <label :for="`adults-${row.id}-email`">El. paštas</label>
                            <input
                                :id="`adults-${row.id}-email`"
                                v-model="row.email"
                                type="email"
                                class="v3-input"
                                :disabled="!canManage || savingRowId===row.id"
                            >
                        </div>
                        <div class="v3-field">
                            <label :for="`adults-${row.id}-role`">Šeimos rolė</label>
                            <select
                                :id="`adults-${row.id}-role`"
                                v-model="row.role_in_family"
                                class="v3-input"
                                :disabled="!canManage || savingRowId===row.id"
                            >
                                <option v-for="r in ROLES" :key="r.value" :value="r.value">{{ r.label }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="adults-check">
                            <input
                                v-model="row.is_primary"
                                type="checkbox"
                                :disabled="!canManage || savingRowId===row.id"
                            >
                            <span>Administratorius (Primary)</span>
                        </label>
                        <span class="ml-auto flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="v3-btn v3-btn-ink v3-btn-sm"
                                :disabled="!canManage || savingRowId===row.id"
                                @click="updateAdult(row)"
                            >
                                <span v-if="savingRowId===row.id">Saugoma…</span>
                                <span v-else>Išsaugoti</span>
                            </button>
                            <button
                                type="button"
                                class="v3-btn v3-btn-line v3-btn-sm v3-danger"
                                :disabled="!canManage || savingRowId===row.id"
                                @click="removeAdult(row)"
                            >
                                Šalinti
                            </button>
                        </span>
                    </div>
                </div>

                <p v-if="!adults.length" class="v3-muted m-0 px-[18px] py-8 text-center text-[15px]">
                    Suaugusių narių nėra.
                </p>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.adults-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
    gap: 14px;
}

.adults-row { padding: 16px 18px; }

.adults-check {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 44px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
}
.adults-check input { width: 20px; height: 20px; accent-color: rgb(var(--v3-button)); }
</style>
