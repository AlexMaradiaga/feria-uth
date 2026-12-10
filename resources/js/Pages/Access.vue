<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Layout from '../Components/Layout.vue';

const props = defineProps({ mode: String, token: String, email: String });
const form = useForm({ email: props.email ?? '', password: '', password_confirmation: '', token: props.token ?? '' });
const titles = { login: 'Iniciar sesión', forgot: 'Recuperar acceso', reset: 'Crear contraseña nueva' };
const actions = { login: '/ingresar', forgot: '/recuperar', reset: '/restablecer' };
</script>

<template>
    <Layout>
        <section class="panel mx-auto grid w-full max-w-md gap-5">
            <h1>{{ titles[mode] }}</h1>
            <form class="grid gap-4" @submit.prevent="form.post(actions[mode], { onFinish: () => form.reset('password', 'password_confirmation') })">
                <label>Correo electrónico <input v-model="form.email" type="email" autocomplete="username" required maxlength="254"></label>
                <label v-if="mode !== 'forgot'">Contraseña <input v-model="form.password" type="password" :autocomplete="mode === 'reset' ? 'new-password' : 'current-password'" required :minlength="mode === 'reset' ? 12 : undefined"></label>
                <label v-if="mode === 'reset'">Repite la contraseña <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
                <p v-if="mode === 'reset'" class="quiet">Usa al menos 12 caracteres, con letras y números.</p>
                <button :disabled="form.processing" class="primary">{{ mode === 'forgot' ? 'Enviar enlace' : titles[mode] }}</button>
            </form>
            <Link class="text-link text-sm" :href="mode === 'login' ? '/recuperar' : '/ingresar'">{{ mode === 'login' ? 'Olvidé mi contraseña' : 'Volver a iniciar sesión' }}</Link>
        </section>
    </Layout>
</template>

