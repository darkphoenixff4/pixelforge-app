<template>
    <section :class="$style.mainSection">
        <el-card>
            <template #header>
                Generate New Prompt
            </template>
            <extended-form :form="form" :rules="rules" :action="store()"
                           :preprocess="(data) => ({ ...data, reference_images: data.reference_images.filter((url) => url.trim() !==  '') })"
                           :disable-submit="estimate === null || cantAfford">
                <template #prefix>
                    <el-alert v-if="estimate?.can_afford === false && form.isDirty" type="error">You need up to
                        {{ formatMoney(estimate.max_cost) }} but you have {{ account.formattedAvailable }} available.
                        Please purchase more credits.
                    </el-alert>
                </template>
                <input-type field="prompt" label="Prompt">
                    <template #default="{ value, setValue }">
                        <el-input
                            show-word-limit
                            word-limit-position="outside"
                            type="textarea"
                            autosize
                            maxlength="4000"
                            :model-value="value"
                            @update:modelValue="setValue"></el-input>
                    </template>
                </input-type>
                <input-type field="size" label="Image Size">
                    <template #default="{ value, setValue }">
                        <el-radio-group placeholder="Select..." :model-value="value" @update:modelValue="setValue">
                            <el-radio v-for="item in sizes" :key="item.value" :value="item.value">{{
                                    item.title
                                }}
                            </el-radio>
                        </el-radio-group>
                    </template>
                </input-type>
                <input-type field="quality" label="Image Quality">
                    <template #default="{ value, setValue }">
                        <el-radio-group placeholder="Select..." :model-value="value" @update:modelValue="setValue">
                            <el-radio v-for="item in qualities" :key="item.value" :value="item.value">{{
                                    item.title
                                }}
                            </el-radio>
                        </el-radio-group>
                    </template>
                </input-type>
                <input-type v-for="(url, i) in form.reference_images" :key="i" :field="`reference_images.${i}`"
                            :label="i === 0 ? 'Reference images' : ''">
                    <template #default="{ value, setValue }">
                        <div :class="$style.referenceRow">
                            <el-image :src="value" fit="cover" :class="$style.thumb">
                                <template #error>
                                    <div :class="$style.thumbEmpty"/>
                                </template>
                            </el-image>
                            <el-input :model-value="value" @update:model-value="setValue" :placeholder="placeholder"
                                      clearable/>
                            <el-button v-if="form.reference_images.length > 1" :icon="Delete" circle
                                       @click="form.reference_images.splice(i, 1)"/>
                        </div>
                    </template>
                </input-type>
                <el-form-item label-position="left">
                    <el-button v-if="form.reference_images.length < 4" @click="form.reference_images.push('')">
                        Add reference image
                    </el-button>
                </el-form-item>
                <el-form-item v-if="estimate" label="Estimated Cost" label-position="left">
                    {{ formatMoney(estimate.expected_cost) }} (up to {{ formatMoney(estimate.max_cost) }})
                </el-form-item>
                <el-form-item label="Current Balance" label-position="left">
                    {{ account.formattedBalance }}
                </el-form-item>
            </extended-form>
        </el-card>
    </section>
</template>

<script setup lang="ts">
import CreditAccount, {type ICreditAccount} from "@/models/credit-account";
import {type DropdownList} from "@/types";
import {ImageSize, type ImageSizeFlagType} from "@/models/enums/image-size";
import {ImageQuality, type ImageQualityFlagType} from "@/models/enums/image-quality";
import {useForm, useHttp} from "@inertiajs/vue3";
import {watchDebounced} from "@vueuse/core";
import {z} from "zod";
import {store} from "@/actions/App/Http/Controllers/GenerationController";
import estimateRoute from "@/actions/App/Http/Controllers/EstimateGenerationController";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import InputType from "@/components/forms/InputType.vue";
import {Delete} from "@element-plus/icons-vue";
import {ref, computed} from "vue";
import {formatMoney} from "@/models/utils/formatters";

interface Estimate {
    expected_cost: string;
    max_cost: string;
    available_credit: string;
    can_afford: boolean;
}

const props = defineProps<{
    credits: ICreditAccount;
    sizes: DropdownList,
    qualities: DropdownList,
    defaults: {
        size: ImageSizeFlagType,
        quality: ImageQualityFlagType
    },
}>();
const account = computed(() => CreditAccount.fromJson(props.credits));
const placeholder = "https://...";

const form = useForm({
    prompt: "",
    size: props.defaults.size,
    quality: props.defaults.quality,
    reference_images: [""] as string[]
});
const rules = z.object({
    prompt: z.string().trim().min(1, "Enter a prompt").max(4000),
    size: z.literal(ImageSize.values()),
    quality: z.literal(ImageQuality.values()),
    reference_images: z.array(z.url({protocol: /^https?$/})).max(4),
});

const estimateRequest = useHttp<ReturnType<typeof form.data>, Estimate>({
    prompt: "",
    size: props.defaults.size,
    quality: props.defaults.quality,
    reference_images: [""] as string[]
});
const estimate = ref<Estimate | null>(null);
const estimateError = ref<string | null>(null);
const cantAfford = computed(() => {
    return estimate.value?.can_afford === false;
})

watchDebounced(
    () => form.data(),
    (data) => {
        if (data.prompt.trim() === "") {
            estimate.value = null;
            return;
        }

        Object.assign(estimateRequest, {
            ...data, reference_images: data.reference_images.filter((url) =>
                url.trim() !== "")
        });

        estimateRequest.get(estimateRoute().url, {
            onSuccess: (response: Estimate) => {
                estimate.value = response;
                estimateError.value = null;
            },
            onError: () => {
                estimate.value = null;
            },
            onHttpException: (response) => {
                estimate.value = null;
                try {
                    estimateError.value = JSON.parse(response.data).message ?? "Unable to get an estimate right now.";
                } catch {
                    estimateError.value = "Unable to get an estimate right now.";
                }
            },
            onNetworkError: () => {
                estimate.value = null;
                estimateError.value = "Unable to reach the server.";
            },
        }).catch(() => {
            // Already handled above
        })
    },
    {debounce: 600, deep: true}
)

</script>

<style module>

.mainSection {
    width: min(var(--site-width), 100%);
    margin-inline: auto;
}

.referenceRow {
    display: flex;
    gap: 8px;
    align-items: center;
    width: 100%;
}

.thumb, .thumbEmpty {
    flex: none;
    width: 32px;
    height: 32px;
    border-radius: var(--el-border-radius-base);
}

.thumbEmpty {
    background: var(--el-fill-color);
}
</style>
