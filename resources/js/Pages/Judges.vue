<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Layout from '../Components/Layout.vue';

defineProps({ judges: Array, localAccess: Boolean, accessLink: Object });
const form = useForm({ name: '', email: '' });
const sending = ref(null);
function reset(judge) {
    sending.value = judge;
    router.post('/admin/jurados/' + judge + '/recuperar', {}, { onFinish: () => { sending.value = null; } });
}
</script>

<template>
    <Layout>
        <h1>Jurado</h1>
        <section class="panel grid gap-4">
            <h2>Agregar juez</h2>
            <p v-if="localAccess" class="quiet">Al crear la cuenta se genera un enlace para que el juez elija su contraseña.</p>
            <p v-else class="quiet">Después de crear la cuenta, envía el enlace de acceso al correo del juez.</p>
            <form class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="form.post('/admin/jurados', { onSuccess: () => form.reset() })">
                <label>Nombre <input v-model="form.name" required maxlength="150"></label>
                <label>Correo <input v-model="form.email" required type="email" maxlength="254"></label>
                <button class="primary" :disabled="form.processing">Crear cuenta</button>
            </form>
        </section>
        <section v-if="accessLink" class="panel grid gap-3" aria-label="Enlace de acceso">
            <h2>Acceso de {{ accessLink.name }}</h2>
            <p class="quiet">El enlace se puede usar una vez y vence en {{ accessLink.minutes }} minutos. Para probar, ábrelo en una ventana privada en esta computadora.</p>
            <label>Enlace para crear la contraseña
                <input :value="accessLink.url" readonly @focus="$event.target.select()">
            </label>
        </section>
        <section class="panel grid gap-3" aria-label="Cuentas de jurado">
            <p v-if="!judges.length" class="quiet">Todavía no hay cuentas de jurado.</p>
            <div v-for="judge in judges" :key="judge.id" class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 py-3 last:border-0">
                <div><p class="font-medium">{{ judge.name }}</p><p class="quiet">{{ judge.email }}</p></div>
                <button class="secondary" :disabled="!judge.habilitado || sending !== null" @click="reset(judge.id)">
                    {{ localAccess ? 'Generar enlace de acceso' : 'Enviar enlace de acceso' }}
                </button>
            </div>
        </section>
    </Layout>
</template>

