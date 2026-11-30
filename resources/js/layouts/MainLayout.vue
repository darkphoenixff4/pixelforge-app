<template>
    <slot/>
</template>

<script setup lang="ts">
import {router} from "@inertiajs/vue3";
import {onMounted, onUnmounted, ref} from 'vue';
import {ElNotification as notify} from "element-plus";
import {CloseBold} from '@element-plus/icons-vue'

let stopListening: (() => void) | undefined;

onMounted(() => {
    stopListening = router.on('flash', e => {

        if (e.detail.flash.toast) {
            notify({
                ...e.detail.flash.toast,
                progress: true
            })
        }
    });
});

onUnmounted(() => stopListening?.());
</script>
