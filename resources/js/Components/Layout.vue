<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';

import { onMounted, onUnmounted, ref } from 'vue';

const page = usePage();
const processing = ref(false);
let removeStart;
let removeFinish;
onMounted(() => {
    removeStart = router.on('start', () => { processing.value = true; });
    removeFinish = router.on('finish', () => { processing.value = false; });
});
onUnmounted(() => {
    removeStart?.();
    removeFinish?.();
});
const universityLogo = '/uth-icons/uth-180.png';
</script>

<template>
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8">
            <Link href="/" class="inline-flex items-center gap-3 font-bold tracking-tight text-teal-900">
                <img :src="universityLogo" width="48" height="48" alt="">
                Feria del Ingenio UTH
            </Link>
            <nav v-if="page.props.account" aria-label="Navegación principal" class="flex flex-wrap items-center gap-4 text-sm">
                <template v-if="page.props.account.rol === 'admin'">
                    <Link class="text-link" href="/admin/ferias">Ferias</Link>
                    <Link class="text-link" href="/admin/jurados">Jurado</Link>
                </template>
                <Link v-else class="text-link" href="/mis-proyectos">Mis proyectos</Link>
                <Link class="secondary" href="/salir" method="post" as="button">Cerrar sesión</Link>
            </nav>
        </div>
    </header>
    <main class="mx-auto grid w-full min-w-0 max-w-7xl gap-6 px-4 py-7 sm:px-8">
        <p v-if="processing" role="status" class="fixed bottom-4 left-4 z-50 rounded-md bg-teal-900 px-4 py-2 text-white shadow">Procesando…</p>
        <p v-if="page.props.status" role="status" class="rounded-md border border-teal-300 bg-teal-50 p-3 text-sm">{{ page.props.status }}</p>
        <ul v-if="Object.keys(page.props.errors ?? {}).length" role="alert" class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900">
            <li v-for="(error, field) in page.props.errors" :key="field">{{ error }}</li>
        </ul>
        <slot />
    </main>
    <footer class="mx-auto mt-auto flex w-full max-w-7xl justify-end border-t border-slate-200 px-4 py-4 text-xs font-semibold text-slate-600 sm:px-8">
        DevFortress
    </footer>
</template>

