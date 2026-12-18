<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ fair: Object, sources: Object });
const form = useForm({
    faculty: props.fair?.facultad ?? '',
    registrations: props.sources?.registrations ?? '',
    catalog: props.sources?.catalog ?? '',
});

function save() {
    if (props.fair) {
        form.patch('/admin/ferias/' + props.fair.id + '/fuentes');
    } else {
        form.post('/admin/ferias/fuentes');
    }
}
</script>

<template>
    <form class="grid gap-4" @submit.prevent="save">
        <label>Facultad
            <input v-model="form.faculty" required maxlength="120" placeholder="Ej. Ingeniería">
        </label>
        <label>Enlace de inscripciones
            <input v-model="form.registrations" type="url" required maxlength="2048" placeholder="Enlace de Google Sheets">
        </label>
        <label>Enlace del catálogo
            <input v-model="form.catalog" type="url" required maxlength="2048" placeholder="Enlace de Google Sheets o SharePoint">
        </label>
        <button class="primary justify-self-start" :disabled="form.processing">
            {{ form.processing ? 'Guardando…' : (fair ? 'Guardar fuentes' : 'Registrar edición') }}
        </button>
    </form>
</template>
