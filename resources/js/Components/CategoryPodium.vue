<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({ groups: { type: Array, required: true } });
const selected = ref(null);
const page = ref(1);
const pageSize = 7;
const group = computed(() => props.groups.find(item => item.id === selected.value) ?? null);
const pendingPages = computed(() => Math.max(1, Math.ceil((group.value?.cola.length ?? 0) / pageSize)));
const visibleQueue = computed(() => group.value?.cola.slice((page.value - 1) * pageSize, page.value * pageSize) ?? []);

watch(() => props.groups, (groups) => {
    if (!groups.some(item => item.id === selected.value)) {
        selected.value = (groups.find(item => item.puestos.length) ?? groups.find(item => item.detectados) ?? groups[0])?.id ?? null;
    }
    page.value = Math.min(page.value, pendingPages.value);
}, { immediate: true });
watch(selected, () => { page.value = 1; });

const medals = {
    1: 'border-amber-300 bg-amber-50 text-amber-950',
    2: 'border-slate-300 bg-slate-100 text-slate-900',
    3: 'border-orange-300 bg-orange-50 text-orange-950',
};
</script>

<template>
    <section class="panel grid gap-4" aria-label="Podio por categoría">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2>Podio por categoría</h2>
            <label v-if="groups.length" class="w-full sm:max-w-sm">Categoría
                <select v-model="selected">
                    <option v-for="item in groups" :key="item.id" :value="item.id">{{ item.categoria }}</option>
                </select>
            </label>
        </div>
        <p v-if="!group" class="quiet">Todavía no hay proyectos clasificados.</p>
        <template v-else>
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-indigo-100 px-3 py-1 text-sm font-semibold text-indigo-900">{{ group.detectados }} jueces detectados</span>
                <span v-if="group.pendientes" class="rounded-full bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-950">{{ group.pendientes }} pendientes</span>
                <span v-if="group.detectados < 2" class="quiet">Se requieren al menos dos jueces.</span>
            </div>
            <div v-if="group.puestos.length" class="grid gap-2 md:grid-cols-3">
                <article v-for="project in group.puestos" :key="project.id" class="rounded-xl border p-3" :class="medals[project.puesto]">
                    <p class="text-sm font-semibold">{{ project.puesto }}.° puesto</p>
                    <h3 class="mt-1 font-semibold">{{ project.titulo }}</h3>
                    <p class="mt-1 text-sm">{{ project.clase }} · {{ project.docente }}</p>
                    <p class="mt-2 text-xl font-bold">{{ Number(project.promedio).toFixed(2) }} <span class="text-sm font-medium">/ 100</span></p>
                    <p class="text-sm">Suma {{ Number(project.suma).toFixed(2) }} · {{ project.entregadas }}/{{ group.requeridos }} evaluaciones</p>
                </article>
            </div>
            <p v-else class="rounded-lg bg-indigo-50 p-3 text-sm text-indigo-950">Aún no hay proyectos evaluados por todo el jurado de esta categoría.</p>
            <section v-if="group.cola.length" class="grid gap-2 border-t border-slate-200 pt-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="font-semibold">En cola</h3>
                    <p class="quiet">Orden por promedio parcial</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-700">
                            <tr><th scope="col" class="px-3 py-2">Proyecto</th><th scope="col" class="px-3 py-2 text-right">Evaluaciones</th><th scope="col" class="px-3 py-2 text-right">Promedio parcial</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="project in visibleQueue" :key="project.id" class="border-b border-slate-200">
                                <th scope="row" class="px-3 py-2 font-medium">{{ project.titulo }}<span class="quiet block">{{ project.clase }}</span></th>
                                <td class="px-3 py-2 text-right">{{ project.entregadas }}/{{ group.requeridos }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    {{ project.promedio === null ? 'Sin notas' : Number(project.promedio).toFixed(2) + ' / 100' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav v-if="pendingPages > 1" class="flex items-center gap-3 text-sm" aria-label="Páginas de proyectos en cola">
                    <button type="button" class="secondary" :disabled="page === 1" @click="page--">Anterior</button>
                    <span>{{ page }} de {{ pendingPages }}</span>
                    <button type="button" class="secondary" :disabled="page === pendingPages" @click="page++">Siguiente</button>
                </nav>
            </section>
        </template>
    </section>
</template>

