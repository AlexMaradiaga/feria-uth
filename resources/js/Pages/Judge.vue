<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Layout from '../Components/Layout.vue';

const props = defineProps({ proyectos: Array, modalidad: String, totalAsignados: Number });
const statusFilter = ref('pendientes');

const modalities = {
    todas: 'Todas',
    virtual: 'Virtual / Teledocencia',
    presencial: 'Presenciales',
};
const pending = computed(() => props.proyectos.filter(project => !project.enviado_en));
const evaluated = computed(() => props.proyectos.filter(project => project.enviado_en));
const states = computed(() => [
    { value: 'pendientes', label: 'Pendientes', count: pending.value.length },
    { value: 'evaluados', label: 'Evaluados', count: evaluated.value.length },
    { value: 'todos', label: 'Todos', count: props.proyectos.length },
]);
const visibleProjects = computed(() => ({
    pendientes: pending.value,
    evaluados: evaluated.value,
    todos: [...pending.value, ...evaluated.value],
})[statusFilter.value]);
</script>

<template>
    <Layout>
        <header class="rounded-2xl bg-gradient-to-br from-slate-950 via-indigo-950 to-teal-800 px-5 py-6 text-white sm:px-8">
            <h1 class="text-white">Mis proyectos</h1>
            <dl v-if="totalAsignados" class="mt-5 grid max-w-sm grid-cols-2 gap-3">
                <div class="rounded-xl bg-white/10 px-4 py-2">
                    <dt class="text-sm text-amber-200">Pendientes</dt>
                    <dd class="text-2xl font-semibold tabular-nums">{{ pending.length }}</dd>
                </div>
                <div class="rounded-xl bg-white/10 px-4 py-2">
                    <dt class="text-sm text-emerald-200">Evaluados</dt>
                    <dd class="text-2xl font-semibold tabular-nums">{{ evaluated.length }}</dd>
                </div>
            </dl>
        </header>

        <section v-if="totalAsignados" aria-label="Filtros de proyectos" class="grid gap-4 rounded-2xl border border-indigo-100 bg-white p-4 lg:grid-cols-2">
            <div>
                <p class="mb-2 text-sm font-semibold text-slate-700">Estado</p>
                <div class="flex flex-wrap gap-1.5 rounded-xl bg-slate-100 p-1.5" role="group" aria-label="Estado de evaluación">
                    <button v-for="state in states" :key="state.value" type="button"
                        class="rounded-lg px-3 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                        :class="statusFilter === state.value ? 'bg-indigo-700 text-white' : 'text-slate-700 hover:bg-white'"
                        :aria-pressed="statusFilter === state.value" @click="statusFilter = state.value">
                        {{ state.label }} <span class="ml-1 tabular-nums">{{ state.count }}</span>
                    </button>
                </div>
            </div>
            <div>
                <p class="mb-2 text-sm font-semibold text-slate-700">Modalidad</p>
                <nav class="flex flex-wrap gap-1.5 rounded-xl bg-teal-50 p-1.5" aria-label="Modalidad de participación">
                    <Link v-for="(label, value) in modalities" :key="value"
                        :href="'/mis-proyectos?modalidad=' + value" preserve-state preserve-scroll
                        class="rounded-lg px-3 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700"
                        :class="modalidad === value ? 'bg-teal-800 text-white' : 'text-teal-900 hover:bg-white'"
                        :aria-current="modalidad === value ? 'true' : undefined">
                        {{ label }}
                    </Link>
                </nav>
            </div>
        </section>

        <p v-if="!totalAsignados" class="panel quiet">Aún no tienes proyectos asignados.</p>
        <p v-else-if="!visibleProjects.length" class="panel quiet" role="status">
            {{ statusFilter === 'pendientes' ? 'No tienes evaluaciones pendientes en esta modalidad.'
                : statusFilter === 'evaluados' ? 'Aún no hay evaluaciones enviadas en esta modalidad.'
                : 'No tienes proyectos asignados en esta modalidad.' }}
        </p>
        <section v-else class="grid gap-3 md:grid-cols-2" aria-label="Proyectos del jurado">
            <article v-for="project in visibleProjects" :key="project.id"
                class="grid content-between gap-3 rounded-xl border border-l-4 p-4"
                :class="project.enviado_en ? 'border-emerald-200 border-l-emerald-600 bg-emerald-50'
                    : 'border-amber-200 border-l-amber-500 bg-amber-50'">
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                    <span class="rounded-full px-2.5 py-1"
                        :class="project.enviado_en ? 'bg-emerald-200 text-emerald-950' : 'bg-amber-200 text-amber-950'">
                        {{ project.enviado_en ? 'Evaluado' : 'Pendiente' }}
                    </span>
                    <span class="rounded-full px-2.5 py-1"
                        :class="project.modalidad === 'virtual' ? 'bg-indigo-100 text-indigo-900' : 'bg-sky-100 text-sky-900'">
                        {{ project.modalidad === 'virtual' ? modalities.virtual : project.modalidad === 'presencial' ? 'Presencial' : project.modalidad }}
                    </span>
                </div>
                <div class="min-w-0">
                    <h2 class="break-words text-lg">{{ project.titulo }}</h2>
                    <p class="mt-1 text-sm text-slate-700">{{ project.clase }} · {{ project.fair }}</p>
                </div>
                <Link :href="'/mis-proyectos/' + project.id"
                    :class="project.enviado_en ? 'secondary' : 'primary'" class="justify-self-start">
                    {{ project.enviado_en ? 'Ver evaluación enviada' : 'Evaluar proyecto' }}
                </Link>
            </article>
        </section>
    </Layout>
</template>
