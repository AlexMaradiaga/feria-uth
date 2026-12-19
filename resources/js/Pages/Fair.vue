<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Layout from '../Components/Layout.vue';
import FairSourcesForm from '../Components/FairSourcesForm.vue';
import CategoryPodium from '../Components/CategoryPodium.vue';

const props = defineProps({
    fair: Object, proyectos: Object, categorias: Array, judges: Array, classes: Array, careers: Array,
    asignaciones: Object, deliveries: Object, filters: Object, smsEnabled: Boolean, fuentes: Object, resumen: Object,
    historialFuentes: Array,
    podios: Array, juradosPorCategoria: [Object, Array],
});
const base = '/admin/ferias/' + props.fair.id;
const rubrica = useForm({ criteria: [...props.fair.rubrica] });
const selection = useForm({ project_ids: [], judge_ids: [] });
const filter = useForm({ category: props.filters.category ?? '', clase: props.filters.clase ?? '', carrera: props.filters.carrera ?? '', modalidad: props.filters.modalidad ?? '', revision: props.filters.revision ?? '', estado: props.filters.estado ?? '' });
const metrics = { inscritos: {}, revision: { revision: '1' }, asignados: { estado: 'asignados' }, publicados: { estado: 'publicados' } };
function applyFilters(values) {
    filter.category = '';
    filter.clase = '';
    filter.carrera = '';
    filter.modalidad = '';
    filter.revision = '';
    filter.estado = values.estado ?? '';
    filter.revision = values.revision ?? '';
    filter.get(base, {
        onSuccess: () => { selection.project_ids = []; section.value = 'proyectos'; },
    });
}
const lowScoreReasons = {
    proyecto_no_funciona: 'El proyecto no funciona',
    alumnado_no_domina_tema: 'El alumnado no dominaba el tema',
    equipo_ausente: 'No había nadie para ser evaluado',
};
const busy = ref(false);
const loadingHistory = ref(false);
function loadHistory() {
    loadingHistory.value = true;
    router.reload({ only: ['historialFuentes'], onFinish: () => { loadingHistory.value = false; } });
}
const section = ref('proyectos');
const sections = [['proyectos', 'Proyectos'], ['podio', 'Podio'], ['configuracion', 'Configuración']];
const metricColors = {
    inscritos: 'border-indigo-200 bg-indigo-50 text-indigo-950',
    revision: 'border-amber-200 bg-amber-50 text-amber-950',
    asignados: 'border-cyan-200 bg-cyan-50 text-cyan-950',
    publicados: 'border-emerald-200 bg-emerald-50 text-emerald-950',
};

function required(project) {
    return Math.max(2, props.juradosPorCategoria[project.categoria_id] ?? 0);
}

function submitted(id) {
    return (props.asignaciones[id] ?? []).filter(review => review.enviado_en && review.nota_total !== null).length;
}

function selectable(project) {
    return project.categoria_id && !project.observacion_revision && !project.categoria_manual && project.nota_publicada === null;
}

function selectPage() {
    selection.project_ids = props.proyectos.data.filter(selectable).map(project => project.id);
}
const channels = ref({});
const smsConsent = ref({});
const estado = { pending: 'Pendiente de envío', sending: 'En proceso de envío o conciliación', sent: 'Aceptado por el proveedor', failed: 'Rechazado por el proveedor' };

function action(url, data = {}, method = 'post') {
    busy.value = true;
    router[method](base + url, data, { preserveScroll: true, onFinish: () => { busy.value = false; } });
}

function titleFor(id) {
    return props.categorias.find(category => category.id === id)?.nombre ?? 'Sin categoría';
}

function publish(id) {
    if (window.confirm('¿Publicar la nota final y programar el aviso al equipo?')) {
        action('/proyectos/' + id + '/publicar', { canal: channels.value[id] ?? 'email', sms_consent: smsConsent.value[id] ?? false });
    }
}
</script>

<template>
    <Layout>
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-gradient-to-br from-slate-950 via-indigo-950 to-teal-900 px-5 py-5 text-white sm:px-7">
            <div>
                <h1 class="text-2xl sm:text-3xl">{{ fair.nombre }}</h1>
                <p v-if="fair.facultad" class="mt-1 text-sm text-indigo-100">{{ fair.facultad }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link href="/admin/ferias?historial=1" class="secondary text-slate-900">Ver ediciones</Link>
                <button v-if="fuentes.registradas" type="button" class="primary"
                    :disabled="busy"
                    @click="action('/actualizar')">{{ busy ? 'Procesando…' : 'Actualizar desde las hojas' }}</button>
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Seguimiento de proyectos">
            <div v-for="[key, label] in Object.entries({ inscritos: 'Inscritos', revision: 'Por revisar', asignados: 'Con jurado', publicados: 'Resultados publicados' })"
                :key="key" class="rounded-xl border px-3 py-2 sm:px-4" :class="metricColors[key]">
                <dt><button type="button" class="text-link text-sm font-medium" :disabled="filter.processing" @click="applyFilters(metrics[key])">{{ label }}</button></dt>
                <dd class="text-2xl font-semibold">{{ resumen[key] }}</dd>
            </div>
        </dl>

        <nav class="grid grid-cols-3 gap-1 rounded-xl border border-indigo-100 bg-indigo-50 p-1" aria-label="Secciones de la feria">
            <button v-for="[key, label] in sections" :key="key" type="button" :aria-pressed="section === key"
                class="rounded-lg px-2 py-2 text-sm font-semibold"
                :class="section === key ? 'bg-indigo-800 text-white' : 'text-indigo-900 hover:bg-indigo-100'"
                @click="section = key">{{ label }}</button>
        </nav>
        <CategoryPodium v-show="section === 'podio'" :groups="podios" />
        <div v-show="section === 'configuracion'" class="grid gap-3 lg:grid-cols-2">
            <details class="panel">
                <summary class="cursor-pointer font-semibold">Fuentes de la feria</summary>
                <p v-if="!fuentes.registradas" class="quiet mt-3">Esta edición aún no tiene enlaces configurados.</p>
                <p v-else-if="fuentes.ultima_actualizacion" class="quiet mt-3">Última actualización registrada: {{ fuentes.ultima_actualizacion }}</p>
                <p v-else class="quiet mt-3">Pulsa Actualizar desde las hojas para comprobar los enlaces y leer los proyectos.</p>
                <div class="mt-4">
                    <FairSourcesForm :key="fair.id + '|' + fuentes.registrations + '|' + fuentes.catalog + '|' + fair.facultad" :fair="fair" :sources="fuentes" />
                    <button type="button" class="secondary mt-4" :disabled="loadingHistory" @click="loadHistory">Consultar historial de enlaces</button>
                    <p v-if="historialFuentes?.length === 0" class="quiet mt-3">Aún no hay cambios de enlaces registrados en el historial.</p>
                    <ul v-if="historialFuentes?.length" class="mt-3 grid gap-3">
                        <li v-for="event in historialFuentes" :key="event.id" class="break-all border-t border-slate-200 pt-3">
                            <p class="font-semibold">{{ event.usuario }} · {{ event.fecha }}</p>
                            <div v-for="(change, source) in event.cambios" :key="source" class="mt-2 text-sm">
                                <p class="font-medium">{{ source === 'catalog' ? 'Catálogo' : 'Inscripciones' }}</p>
                                <p>Anterior · {{ change.anterior ?? 'Sin enlace' }}</p>
                                <p>Actual · {{ change.actual }}</p>
                            </div>
                        </li>
                    </ul>
                </div>
            </details>
            <details class="panel">
                <summary class="cursor-pointer font-semibold">Rúbrica de evaluación</summary>
                <p class="quiet mt-3">{{ fair.rubrica_bloqueada ? 'Rúbrica fijada al crear las asignaciones.' : 'El administrador puede editar y guardar la rúbrica antes de la primera asignación.' }}</p>
                <form class="mt-4 grid gap-3" @submit.prevent="rubrica.patch(base + '/rubrica', { preserveScroll: true })">
                    <div v-for="(_, index) in rubrica.criteria" :key="index" class="flex items-end gap-2">
                        <label class="flex-1">Criterio {{ index + 1 }} <input v-model="rubrica.criteria[index]" required maxlength="240" :readonly="fair.rubrica_bloqueada"></label>
                        <button v-if="!fair.rubrica_bloqueada && rubrica.criteria.length > 1" type="button" class="secondary" @click="rubrica.criteria.splice(index, 1)">Quitar</button>
                    </div>
                    <div v-if="!fair.rubrica_bloqueada" class="flex flex-wrap gap-2">
                        <button type="button" class="secondary" :disabled="rubrica.criteria.length >= 30" @click="rubrica.criteria.push('')">Agregar criterio</button>
                        <button class="primary" :disabled="rubrica.processing">Guardar rúbrica</button>
                    </div>
                </form>
            </details>

        </div>
        <div v-show="section === 'proyectos'" class="grid gap-3">
            <section class="panel grid gap-4">
                <h2>Proyectos inscritos</h2>
                <form class="grid items-end gap-3 md:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]" @submit.prevent="filter.get(base, { onSuccess: () => { selection.project_ids = []; } })">
                    <label>Categoría
                        <select v-model="filter.category">
                            <option value="">Todas</option>
                            <option v-for="item in categorias" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                        </select>
                    </label>
                    <label v-if="careers?.length">Carrera
                        <select v-model="filter.carrera">
                            <option value="">Todas</option>
                            <option v-for="item in careers" :key="item">{{ item }}</option>
                        </select>
                    </label>
                    <label>Clase
                        <select v-model="filter.clase">
                            <option value="">Todas</option>
                            <option v-for="item in classes" :key="item">{{ item }}</option>
                        </select>
                    </label>
                    <label>Modalidad
                        <select v-model="filter.modalidad"><option value="">Todas</option><option value="virtual">Virtual</option><option value="presencial">Presencial</option></select>
                    </label>
                    <label>Estado
                        <select :value="filter.revision || filter.estado" @change="filter.revision = $event.target.value === '1' ? '1' : ''; filter.estado = $event.target.value === '1' ? '' : $event.target.value">
                            <option value="">Todos</option><option value="1">Por revisar</option><option value="asignados">Con jurado</option><option value="publicados">Resultados publicados</option>
                        </select>
                    </label>
                    <button class="secondary" :disabled="filter.processing">Filtrar</button>
                    <button type="button" class="secondary" :disabled="filter.processing" @click="applyFilters({})">Limpiar filtros</button>
                </form>
            </section>

            <form class="panel grid gap-4" @submit.prevent="selection.post(base + '/asignaciones', {preserveScroll: true, onSuccess: () => selection.reset()})">
                <h2>Asignar jurado</h2>
                <p v-if="!judges.length" class="quiet"><Link href="/admin/jurados" class="text-link">Crea una cuenta de jurado</Link> para hacer asignaciones.</p>
                <div v-else class="flex flex-wrap gap-4">
                    <label v-for="judge in judges" :key="judge.id" class="flex items-center gap-2">
                        <input v-model="selection.judge_ids" type="checkbox" :value="judge.id">{{ judge.name }}
                    </label>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="secondary" :disabled="!proyectos.data.some(selectable)" @click="selectPage">Seleccionar listos de esta página</button>
                    <button type="button" class="secondary" :disabled="!selection.project_ids.length" @click="selection.project_ids = []">Deseleccionar todos</button>
                    <button class="primary" :disabled="selection.processing || !selection.project_ids.length || !selection.judge_ids.length">Asignar {{ selection.project_ids.length }} proyecto(s)</button>
                </div>
            </form>

            <p v-if="!proyectos.data.length" class="panel quiet">No hay proyectos para estos filtros.</p>
            <section v-else class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Proyectos">
                <article v-for="project in proyectos.data" :key="project.id" class="grid gap-2 px-3 py-2.5 sm:px-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">{{ project.titulo }}</h3>
                            <p class="text-sm font-medium" :class="asignaciones[project.id]?.length ? 'text-teal-800' : 'text-slate-600'">{{ asignaciones[project.id]?.length ? 'Con jurado · ' + asignaciones[project.id].map(review => review.name).join(', ') : 'Pendiente de asignación' }}</p>
                            <p class="quiet">Clase: {{ project.clase }}<template v-if="project.carrera"> · {{ project.carrera }}</template> · <span class="capitalize">{{ project.modalidad }}</span></p>
                            <p class="quiet">{{ titleFor(project.categoria_id) }}<span v-if="project.docente"> · {{ project.docente }}</span></p>

                        </div>
                        <label v-if="selectable(project)" class="flex items-center gap-2">
                            <input v-model="selection.project_ids" type="checkbox" :value="project.id" :aria-label="'Seleccionar ' + project.titulo">Seleccionar
                        </label>
                    </div>
                    <p v-if="project.observacion_revision" class="rounded-md bg-amber-50 p-2 text-sm text-amber-950">{{ project.observacion_revision }}</p>

                    <p v-if="project.categoria_manual && !(asignaciones[project.id] ?? []).length" class="rounded-md bg-amber-50 p-2 text-sm text-amber-950">
                        Actualiza las inscripciones para comprobar la categoría con el catálogo de la feria.
                    </p>

                    <details v-if="(asignaciones[project.id] ?? []).length || project.nota_publicada !== null" class="rounded-md bg-slate-50 px-3 py-2">
                            <summary class="cursor-pointer text-sm font-medium text-indigo-900">Evaluaciones · {{ submitted(project.id) }}/{{ required(project) }}</summary>
                        <ul class="mt-2 grid gap-1 text-sm">
                            <li v-for="review in asignaciones[project.id] ?? []" :key="review.id" class="flex flex-wrap items-center gap-2">
                                {{ review.name }} · {{ review.enviado_en ? review.nota_total + '/100' : 'Pendiente' }}
                                <span v-if="review.enviado_en && review.motivo_nota_baja" class="rounded bg-amber-50 px-2 text-amber-950">{{ lowScoreReasons[review.motivo_nota_baja] }}</span>
                                <button v-if="review.enviado_en && project.nota_publicada === null" type="button" class="text-link" :disabled="busy"
                                    @click="action('/proyectos/' + project.id + '/evaluaciones/' + review.id + '/reabrir', {}, 'patch')">Reabrir evaluación</button>
                            </li>
                        </ul>
                        <p v-if="project.nota_publicada !== null" class="font-semibold">Resultado publicado · {{ project.nota_publicada }}/100</p>
                        <form v-else-if="submitted(project.id) === required(project)" class="grid items-end gap-2 sm:grid-cols-[1fr_auto]"
                            @submit.prevent="publish(project.id)">
                            <label>Canal del aviso
                                <select v-model="channels[project.id]">
                                    <option :value="undefined">Correo</option>
                                    <option v-if="smsEnabled" value="sms">SMS</option>
                                </select>
                            </label>
                            <label v-if="channels[project.id] === 'sms'" class="flex items-center gap-2 sm:col-span-2">
                                <input v-model="smsConsent[project.id]" type="checkbox"> El contacto registrado autorizó recibir la nota por SMS.
                            </label>
                            <button class="primary" :disabled="busy || (channels[project.id] === 'sms' && !smsConsent[project.id])">Publicar y notificar</button>
                        </form>
                        <div v-for="notice in deliveries[project.id] ?? []" :key="notice.id" class="flex flex-wrap items-center gap-2 text-sm">
                            <span>{{ notice.canal === 'sms' ? 'SMS' : 'Correo' }} · {{ estado[notice.estado] }}</span>
                            <button v-if="notice.estado === 'failed'" type="button" class="secondary" :disabled="busy"
                                @click="action('/proyectos/' + project.id + '/avisos/' + notice.id + '/reintentar')">Reintentar</button>
                        </div>
                    </details>
                </article>
            </section>
            <nav v-if="proyectos.last_page > 1" class="flex items-center gap-3 text-sm" aria-label="Páginas de proyectos">
                <Link v-if="proyectos.prev_page_url" :href="proyectos.prev_page_url" class="secondary">Anterior</Link>
                <span>Página {{ proyectos.current_page }} de {{ proyectos.last_page }}</span>
                <Link v-if="proyectos.next_page_url" :href="proyectos.next_page_url" class="secondary">Siguiente</Link>
            </nav>
        </div>
    </Layout>
</template>

