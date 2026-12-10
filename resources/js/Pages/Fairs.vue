<script setup>
import { Link } from '@inertiajs/vue3';
import Layout from '../Components/Layout.vue';
import FairSourcesForm from '../Components/FairSourcesForm.vue';

defineProps({ ferias: Array });
</script>

<template>
    <Layout>
        <h1>Ediciones de la feria</h1>
        <section class="panel grid gap-4">
            <p v-if="!ferias.length" class="quiet">Aún no hay ediciones registradas.</p>
            <div v-for="fair in ferias" :key="fair.id">
                <Link class="text-link" :href="'/admin/ferias/' + fair.id">{{ fair.nombre }}</Link>
                <p v-if="fair.facultad" class="quiet">{{ fair.facultad }}</p>
            </div>
        </section>
        <details class="panel" :open="!ferias.length">
            <summary class="cursor-pointer font-semibold">Nueva edición</summary>
            <div class="mt-4"><FairSourcesForm /></div>
        </details>
    </Layout>
</template>
