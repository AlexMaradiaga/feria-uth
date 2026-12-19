<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Layout from '../Components/Layout.vue';

const props = defineProps({ mode: String, token: String, email: String });
const form = useForm({ email: props.email ?? '', password: '', password_confirmation: '', token: props.token ?? '' });
const showPassword = ref(false);
const loginAnimation = '/feria-loading.gif';
const loginStill = '/feria-loading.png';
const pending = { login: 'Ingresando…', forgot: 'Enviando…', reset: 'Guardando…' };
const titles = { login: 'Iniciar sesión', forgot: 'Recuperar acceso', reset: 'Crear contraseña nueva' };
const actions = { login: '/ingresar', forgot: '/recuperar', reset: '/restablecer' };
</script>

<template>
    <Layout>
        <section class="panel mx-auto grid w-full max-w-md gap-5">
            <h1>{{ titles[mode] }}</h1>
            <form class="grid gap-4" @submit.prevent="form.post(actions[mode], { onFinish: () => form.reset('password', 'password_confirmation') })">
                <label>Correo electrónico <input v-model="form.email" type="email" autocomplete="username" required maxlength="254"></label>
                <label v-if="mode !== 'forgot'">Contraseña <input v-model="form.password" :type="showPassword ? 'text' : 'password'" :autocomplete="mode === 'reset' ? 'new-password' : 'current-password'" required :minlength="mode === 'reset' ? 12 : undefined"></label>
                <button v-if="mode !== 'forgot'" type="button" class="secondary justify-self-start" :aria-pressed="showPassword" @click="showPassword = !showPassword">
                    <svg viewBox="0 0 24 24" width="20" height="20" class="mr-1 inline-block align-middle" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>
                        <path v-if="showPassword" d="m3 3 18 18"/>
                    </svg>
                    {{ showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña' }}
                </button>
                <label v-if="mode === 'reset'">Repite la contraseña <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
                <p v-if="mode === 'reset'" class="quiet">Usa al menos 12 caracteres, con letras y números.</p>
                <button :disabled="form.processing" class="primary">{{ form.processing ? pending[mode] : (mode === 'forgot' ? 'Enviar enlace' : titles[mode]) }}</button>
                <div v-if="mode === 'login' && form.processing" class="grid justify-items-center gap-1" role="status">
                    <picture>
                        <source media="(prefers-reduced-motion: reduce)" :srcset="loginStill">
                        <img :src="loginAnimation" alt="" width="320" height="297" class="h-auto w-28 max-w-full">
                    </picture>
                    <span class="sr-only">Cargando Feria del Ingenio UTH</span>
                </div>
            </form>
            <Link class="text-link text-sm" :href="mode === 'login' ? '/recuperar' : '/ingresar'">{{ mode === 'login' ? 'Olvidé mi contraseña' : 'Volver a iniciar sesión' }}</Link>
        </section>
    </Layout>
</template>

