<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Layout from '../Components/Layout.vue';

const props = defineProps({ assignment: Object });
const form = useForm({
    puntajes: props.assignment.criteria.map((_, index) => props.assignment.puntajes[index] ?? null),
    motivo_nota_baja: '',
});
const complete = computed(() => form.puntajes.every(value => Number.isInteger(value) && value >= 0 && value <= 10));
const lowScore = computed(() => complete.value
    && Math.round(form.puntajes.reduce((sum, value) => sum + value, 0) * 1000 / form.puntajes.length) / 100 < 70);
function save(send) {
    form.transform(({ puntajes, motivo_nota_baja }) => ({
        submit: send,
        motivo_nota_baja,
        puntajes: puntajes.map(value => value === '' ? null : value),
    }))
        .patch('/mis-proyectos/' + props.assignment.id, { preserveScroll: true });
}
</script>

<template>
    <Layout>
        <Link class="text-link justify-self-start text-sm" href="/mis-proyectos">Volver a mis proyectos</Link>
        <section class="panel grid gap-3">
            <h1>{{ assignment.titulo }}</h1>
            <p class="quiet">{{ assignment.clase }} · {{ assignment.modalidad === 'virtual' ? 'Virtual / Teledocencia' : 'Presentación en vivo' }}</p>
            <p class="whitespace-pre-wrap">{{ assignment.descripcion }}</p>
            <a v-if="assignment.enlace_presentacion" :href="assignment.enlace_presentacion" target="_blank" rel="noopener noreferrer" class="text-link justify-self-start">Abrir presentación en otra pestaña</a>
        </section>
        <form class="panel grid gap-4" @submit.prevent="save(true)">
            <h2>Rúbrica</h2>
            <p v-if="!assignment.submitted" class="quiet">Asigna una nota entera de 0 a 10 a cada criterio.</p>
            <label v-for="(criterion, index) in assignment.criteria" :key="index" class="grid items-center gap-2 border-b border-slate-200 pb-3 sm:grid-cols-[1fr_7rem]">
                {{ criterion }}
                <input v-model.number="form.puntajes[index]" type="number" min="0" max="10" step="1" inputmode="numeric" :readonly="assignment.submitted">
            </label>
            <p v-if="assignment.submitted" class="font-semibold">Evaluación enviada · {{ assignment.nota_total }}/100</p>
            <p v-if="assignment.submitted && assignment.motivo_nota_baja">{{ assignment.motivo_nota_baja }}</p>
            <div v-if="!assignment.submitted && lowScore" class="rounded-lg bg-amber-50 p-4 text-amber-950">
                <p role="alert" class="font-semibold">La nota es menor que 70. Selecciona el motivo antes de enviar.</p>
                <label for="motivo-nota" class="mt-3 block">Motivo de la nota baja</label>
                <select id="motivo-nota" v-model="form.motivo_nota_baja" class="mt-1">
                    <option value="">Selecciona un motivo</option>
                    <option v-for="(label, value) in assignment.motivos_disponibles" :key="value" :value="value">{{ label }}</option>
                </select>
            </div>
            <div v-if="!assignment.submitted" class="flex flex-wrap gap-3">
                <button type="button" class="secondary" :disabled="form.processing" @click="save(false)">Guardar borrador</button>
                <button type="submit" class="primary" :disabled="form.processing || !complete || (lowScore && !form.motivo_nota_baja)">
                    {{ form.processing ? 'Guardando…' : 'Enviar evaluación' }}
                </button>
            </div>
        </form>
    </Layout>
</template>

