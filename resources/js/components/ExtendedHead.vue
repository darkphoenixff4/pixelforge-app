<template>
    <Head :title="title ? `${title} - Pixelforge App` : 'Pixelforge App'">
        <slot/>
    </Head>>
</template>

<script setup lang="ts">
    import { Head } from '@inertiajs/vue3';

    defineProps({ title: String });
</script>

<style scoped>

</style>
