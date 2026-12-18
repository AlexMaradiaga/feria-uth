<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Layout from '../Components/Layout.vue';

defineProps({ judges: Array, localAccess: Boolean, accessLink: Object });
const form = useForm({ name: '', email: '' });
const sending = ref(null);
const editing = ref(null);
const changes = useForm({ name: '', email: '' });
function edit(judge) {
    editing.value = judge.id;
    changes.name = judge.name;
    changes.email = judge.email;
}
function changeAccess(judge) {
    if (judge.habilitado) {
        if (window.confirm('¿Retirar el acceso de este juez? Se conservarán sus evaluaciones.')) {
            router.delete('/admin/jurados/' + judge.id);
        }
    } else {
        router.post('/admin/jurados/' + judge.id + '/habilitar');
    }
}
const copied = ref(false);
async function copyAccess(url) {
    await navigator.clipboard.writeText(url);
    copied.value = true;
}
function reset(judge, manual = false) {
    copied.value = false;
    sending.value = judge;
    router.post('/admin/jurados/' + judge + '/recuperar', { manual }, { onFinish: () => { sending.value = null; } });
}
</script>

<template>
    <Layout>
        <h1>Jurado</h1>
        <section class="panel grid gap-4">
            <h2>Agregar juez</h2>
            <p v-if="localAccess" class="quiet">Al crear la cuenta se genera un enlace para que el juez elija su contraseña.</p>
            <p v-else class="quiet">Al crear la cuenta se envía el enlace por correo si está disponible. También puedes generarlo para compartirlo.</p>
            <form class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="form.post('/admin/jurados', { onSuccess: () => form.reset() })">
                <label>Nombre <input v-model="form.name" required maxlength="150"></label>
                <label>Correo <input v-model="form.email" required type="email" maxlength="254"></label>
                <button class="primary" :disabled="form.processing">Crear cuenta</button>
            </form>
        </section>
        <section v-if="accessLink" class="panel grid gap-3" aria-label="Enlace de acceso">
            <h2>Acceso de {{ accessLink.name }}</h2>
            <p class="quiet">El enlace se puede usar una vez y vence en {{ accessLink.minutes }} minutos. Compártelo únicamente con el juez para que elija su contraseña.</p>
            <label>Enlace para crear la contraseña
                <input :value="accessLink.url" readonly @focus="$event.target.select()">
            </label>
            <button type="button" class="secondary justify-self-start" @click="copyAccess(accessLink.url)">{{ copied ? 'Enlace copiado' : 'Copiar enlace' }}</button>
        </section>
        <section class="panel grid gap-3" aria-label="Cuentas de jurado">
            <p v-if="!judges.length" class="quiet">Todavía no hay cuentas de jurado.</p>
            <div v-for="judge in judges" :key="judge.id" class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 py-3 last:border-0">
                <form v-if="editing === judge.id" class="flex flex-wrap items-end gap-2" @submit.prevent="changes.patch('/admin/jurados/' + judge.id, { onSuccess: () => editing = null })">
                    <label>Nombre <input v-model="changes.name" required maxlength="150"></label>
                    <label>Correo <input v-model="changes.email" required type="email" maxlength="254"></label>
                    <button class="primary" :disabled="changes.processing">Guardar</button>
                    <button type="button" class="secondary" @click="editing = null">Cancelar</button>
                </form>
                <div v-else><p class="font-medium">{{ judge.name }}</p><p class="quiet">{{ judge.email }}</p></div>
                <button class="secondary" @click="edit(judge)">Editar</button>
                <button class="secondary" @click="changeAccess(judge)">{{ judge.habilitado ? 'Retirar acceso' : 'Habilitar' }}</button>
                <button class="secondary" :disabled="!judge.habilitado || sending !== null" @click="reset(judge.id)">
                    {{ localAccess ? 'Generar enlace de acceso' : 'Enviar enlace de acceso' }}
                </button>
                <button v-if="!localAccess" class="secondary" :disabled="!judge.habilitado || sending !== null" @click="reset(judge.id, true)">Generar enlace para compartir</button>
            </div>
        </section>
    </Layout>
</template>

