<template>
    <main-layout>
        <el-card :class="$style.mainSection">
            <slot/>
        </el-card>
    </main-layout>
</template>

<script setup lang="ts">
import MainLayout from "@/layouts/MainLayout.vue";
</script>

<style module>
.mainSection {
    width: min(30rem, 100%);
    height: fit-content;
    margin: 40px auto;
    padding: 40px;
    border-radius: 8px;
}
</style>
