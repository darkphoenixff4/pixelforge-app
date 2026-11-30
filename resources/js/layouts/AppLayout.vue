<template>
    <main-layout>
        <el-menu
            :default-active="activeIndex"
            mode="horizontal"
            :ellipsis="false"
            @select="onSelect"
            @open="onMenuOpen"
            @close="onMenuClose"
            :class="$style.menu"
        >
            <li :class="[ 'el-menu-item', $style.mainHeader ]">Pixelforge App</li>
            <el-menu-item :index="generate().url">Generate</el-menu-item>
            <el-menu-item :index="history().url">History</el-menu-item>
            <el-menu-item v-if="page.props.auth.user.is_admin" :index="report().url">Admin Report</el-menu-item>

            <el-sub-menu index="account">
                <template #title>
                    <span :class="{ [$style.hidden]: accountMenuOpen }">Credits: ${{ formattedCredits }}</span>
                </template>

                <el-menu-item-group :title="`Logged in as ${page.props.auth.user.name}`">
                    <el-menu-item :index="credits().url">Credits: ${{ formattedCredits }}</el-menu-item>
                    <el-menu-item :index="profile().url">Profile</el-menu-item>
                    <el-menu-item index="logout">Log Out</el-menu-item>
                </el-menu-item-group>
            </el-sub-menu>
        </el-menu>
        <el-main>
            <slot/>
        </el-main>
    </main-layout>
</template>

<script setup lang="ts">
import MainLayout from "@/layouts/MainLayout.vue";
import {ref, computed} from "vue";
import {router, usePage} from "@inertiajs/vue3";
import {create as generate, index as history} from "@/actions/App/Http/Controllers/GenerationController";
import { index as report } from "@/actions/App/Http/Controllers/AdminReportController";
import {index as credits} from "@/actions/App/Http/Controllers/CreditController";
import {edit as profile} from "@/actions/App/Http/Controllers/Settings/ProfileController";
import {logout} from "@/routes";
import {formatMoney} from "@/models/utils/formatters";

const page = usePage();
const accountMenuOpen = ref(false);
const activeIndex = computed(() => page.url.split('?')[0]);
const formattedCredits = computed(() => formatMoney(page.props.availableCredits));

const onSelect = (index: string) => {
    if (index === 'logout') {
        router.post(logout());
        return;
    }
    router.visit(index);
}

const onMenuOpen = (index: string) => {
    if (index === 'account') { accountMenuOpen.value = true; }
};
const onMenuClose = (index: string) => {
    if (index === 'account') { accountMenuOpen.value = false; }
};
</script>

<style module>
.menu {
    width: 100%;
}

:global(.el-menu--horizontal) .mainHeader {
    margin-right: auto;

    &:not(.is-disabled):hover {
        color: inherit;
        background-color: inherit;
        outline: none;
        cursor: inherit;
    }
}

.hidden {
    visibility: hidden;
}
</style>
