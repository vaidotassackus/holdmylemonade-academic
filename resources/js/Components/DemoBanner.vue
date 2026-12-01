<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const page = usePage()
const userRole = computed(() => page.props?.auth?.user?.role ?? page.props?.user?.role ?? null)
const showSwitchToKid = computed(() => userRole.value === 'parent')
const showSwitchToParent = computed(() => userRole.value === 'kid')
</script>

<!-- v3 look: a lemon band above the page (lemon is whatever asks for the visitor's move). -->
<template>
    <div data-demo-banner class="v3 v3-pastel v3-lemon">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2">
            <div class="text-[15px] font-semibold">
                <span class="hidden sm:inline">{{ t('demo.banner') }}</span>
                <span class="sm:hidden">{{ t('demo.bannerShort', 'Demo mode') }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link v-if="showSwitchToKid" href="/demo/start/kid" class="v3-btn v3-btn-soft v3-btn-sm">
                    {{ t('demo.switchToKid', 'Switch to Kid view') }}
                </Link>
                <Link v-if="showSwitchToParent" href="/demo/start/parent" class="v3-btn v3-btn-soft v3-btn-sm">
                    {{ t('demo.switchToParent', 'Switch to Parent view') }}
                </Link>
                <Link href="/register" class="v3-btn v3-btn-ink v3-btn-sm">
                    {{ t('demo.createFamily') }}
                </Link>
                <Link href="/demo/exit" class="v3-link" style="font-size: 14px">
                    {{ t('demo.exit') }}
                </Link>
            </div>
        </div>
    </div>
</template>
