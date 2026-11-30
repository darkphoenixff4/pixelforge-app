<template>
    <el-form-item
        :label="label"
        :prop="field"
        :error="errors">
        <slot name="default" :value="value" :set-value="setValue"></slot>
    </el-form-item>
</template>

<script setup lang="ts">
import {computed, inject} from "vue";
import {get, set} from "ts-dot-prop";
import { formKey } from "@/types";

const props = defineProps<{
    field: string;
    label: string;
}>();
const form = inject(formKey);
if (!form) {
    throw new Error("<input-type> must be used inside <extended-form>.");
}

const value = computed(() => get(form, props.field));
const errors = computed(() => Object.entries(form.errors as Record<string, string>)
    .filter(([key]) => key === props.field || key.startsWith(`${props.field}.`))
    .map(([, message]) => message)
    .join(' ')
);
const setValue = (newValue: any) => {
    set(form, props.field, newValue);
    form.clearErrors(props.field as never);
};
</script>

<style module></style>
