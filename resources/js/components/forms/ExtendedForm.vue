<template>
    <el-form
        :model="form"
        :class="$style.form"
        :disabled="loading || form.processing"
        v-loading="loading || form.processing"
        element-loading-text="Loading..."
        hide-required-asterisk
        :label-position="props.labelPosition"
        :label-width="labelWidth"
        @submit.prevent="onSubmit">
        <slot name="prefix"></slot>
        <slot name="default" :form="form" :loading="form.processing"></slot>
        <slot name="actions" :submit-type="props.submitType" :loading="form.processing" :submit-text="submitText">
            <el-form-item v-if="!props.hideActions" :label-position="centerActions ? 'top' : props.labelPosition" :class="{ [$style.centerActions]: centerActions }">
                <el-button native-type="submit" :type="submitType" :loading="form.processing" :disabled="props.disableSubmit">{{
                        submitText
                    }}
                </el-button>
            </el-form-item>
        </slot>
        <slot name="affix"></slot>
    </el-form>
</template>

<script setup lang="ts" generic="T extends object">
import {provide, computed} from "vue";
import {formKey, type AnyForm} from "@/types";
import type {ZodType} from "zod";
import type {InertiaForm} from "@inertiajs/vue3";
import type {UrlMethodPair} from '@inertiajs/core';

const props = withDefaults(
    defineProps<{
        form: InertiaForm<T>;
        action: UrlMethodPair;
        rules?: ZodType<T>;
        preprocess?: (data: T) => T;
        labelPosition?: "left" | "right" | "top";
        labelWidth?: string;
        submitType?: "primary" | "success" | "warning" | "danger" | "info";
        submitText?: string;
        loading?: boolean;
        hideActions?: boolean;
        centerActions?: boolean;
        disableSubmit?: boolean;
    }>(),
    {
        preprocess: (data: any) => data,
        labelPosition: "left",
        labelWidth: "200px",
        submitText: "Submit",
        loading: false,
        hideActions: false,
        centerActions: false,
        disableSubmit: false
    }
);
const emit = defineEmits<{ submitted: [], validationFailed: [], serverError: [] }>();
let onSubmit: () => void = () => {
    Object.assign(props.form, props.preprocess(props.form.data()));
    if (props.rules) {
        const result = props.rules.safeParse(props.form.data());
        if (!result.success) {
            const errors: Record<string, string> = {};

            for (const issue of result.error.issues) {
                const path = issue.path.map(String).join('.');
                errors[path] ??= issue.message;
            }
            props.form.clearErrors();
            props.form.setError(errors as never);

            emit('validationFailed');

            return;
        }
    }
    props.form.submit(props.action, {
        preserveScroll: true,
        onSuccess: () => emit('submitted'),
        onError: () => emit('serverError')
    });
};

let labelWidth = computed(() => props.labelPosition === 'top' ? "auto" : props.labelWidth);

provide(formKey, props.form as unknown as AnyForm);
</script>

<style module>
.form :global(.el-alert__description) {
    margin: 0;
}
.form :global(.el-input__inner) {
    min-width: 0;
}
.centerActions :global(.el-form-item__content) {
    display: flex;
    justify-content: space-around;
}
</style>
