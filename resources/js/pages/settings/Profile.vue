<template>
    <section :class="$style.mainSection">
        <el-card>
            <template #header>
                Edit Profile
            </template>
            <extended-form :form="form" :action="update()" :rules="rules"
                           submit-text="Save" submit-type="primary">
                <input-type label="Name" field="name">
                    <template #default="{ value, setValue }">
                        <el-input
                            :model-value="value"
                            @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
                    </template>
                </input-type>
                <input-type label="Email" field="email">
                    <template #default="{ value, setValue }">
                        <el-input
                            :model-value="value"
                            @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
                    </template>
                </input-type>
            </extended-form>
        </el-card>
    </section>
</template>

<script setup lang="ts">
import {useForm, usePage} from "@inertiajs/vue3";
import {update} from "@/actions/App/Http/Controllers/Settings/ProfileController";
import {z} from "zod";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import InputType from "@/components/forms/InputType.vue";

const page = usePage();
const form = useForm({
    name: page.props.auth.user.name,
    email: page.props.auth.user.email,
});
const rules = z.object({
    name: z.string().min(1, 'Please enter your name.').max(255),
    email: z.email('Please enter a valid email address.').max(255),
});
</script>

<style module>
.mainSection {
    width: min(var(--site-width), 100%);
    margin-inline: auto;
}
</style>
