<template>
    <section :class="$style.mainSection" v-loading="loadingPage">
        <el-card v-for="generation in history.data" :key="generation.id">
            <div :class="$style.imageDisplay">
                <el-image v-if="generation.imageUrl" :class="$style.imageFrame" :src="generation.imageUrl"
                          fit="contain" :preview-src-list="[generation.imageUrl]"/>
                <div v-else-if="generation.imageExpired" :class="[$style.imageFrame, $style.imageNotice]">Image link
                    expired
                </div>
                <el-alert v-else-if="generation.status === GenerationStatus.Failed.value" :closable="false"
                          :class="$style.imageFrame" type="error">{{ generation.errorMessage }}
                </el-alert>
                <el-alert v-else-if="generation.isRetrying" :closable="false" :class="$style.imageFrame" type="warning">
                    Pixelforge busy - retrying (attempt {{ generation.submissionRetries + 1 }})
                </el-alert>
                <el-skeleton v-else animated :class="$style.imageFrame">
                    <template #template>
                        <el-skeleton-item variant="image" style="width: 100%; height: 100%"/>
                    </template>
                </el-skeleton>
            </div>
            <dl :class="$style.detailList">
                <dt>Status</dt>
                <dd>
                    <el-tag :type="generation.statusTagType">{{ generation.statusLabel }}</el-tag>
                </dd>
                <dt>Prompt</dt>
                <dd>
                    <el-tooltip :content="generation.prompt">
                        <span :class="$style.prompt">
                            {{ generation.prompt }}
                        </span>
                    </el-tooltip>
                </dd>
                <dt>Image Size</dt>
                <dd>{{ generation.sizeLabel }}</dd>
                <dt>Image Quality</dt>
                <dd>{{ generation.qualityLabel }}</dd>
                <dt>Created</dt>
                <dd>
                    <el-tooltip :content="generation.createdAt?.toLocaleString(DateTime.DATETIME_MED)">
                        <span>{{ generation.createdAt?.toRelative() }}</span>
                    </el-tooltip>
                </dd>
                <dt>Cost</dt>
                <dd>
                    {{ generation.costMessage }}
                </dd>
            </dl>
        </el-card>

        <el-empty :class="$style.spanAll" v-if="history.data.length === 0" description="No generations yet">
            <el-button type="primary" @click="router.visit(generate())">Create Generation</el-button>
        </el-empty>

        <el-pagination
            :class="$style.spanAll"
            layout="prev, pager, next"
            hide-on-single-page
            :current-page="history.meta.current_page"
            :page-size="history.meta.per_page"
            :total="history.meta.total"
            @current-change="goToPage"
        />
    </section>
</template>

<script setup lang="ts">
import {ModelCollection, convertCollection} from "@/models/model-object";
import Generation, {type IGeneration} from "@/models/generation";
import {ref, computed, watch} from "vue";
import {router, usePoll} from "@inertiajs/vue3";
import {GenerationStatus} from "@/models/enums/generation-status";
import {DateTime} from "luxon";
import {create as generate, index} from "@/actions/App/Http/Controllers/GenerationController";

const props = defineProps<{
    generations: ModelCollection<IGeneration>
}>();

const history = computed(() => convertCollection(Generation, props.generations));
const hasWaiting = computed(() => history.value.data.some((generation) => !generation.isFinished));

const {start, stop} = usePoll(3000, {only: ["generations"]}, {autoStart: false});
watch(hasWaiting, (waiting) => (waiting ? start() : stop()), {immediate: true});

const loadingPage = ref(false);
const goToPage = (page?: number) =>
    router.visit(index({query: {page}}), {
        only: ["generations"],
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            loadingPage.value = true;
        },
        onFinish: () => {
            loadingPage.value = false;
        },
    });
</script>

<style module>
.mainSection {
    width: min(var(--site-width), 100%);
    margin-inline: auto;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--el-main-padding);

    @media (width < 800px) {
        & {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (width < 400px) {
        & {
            grid-template-columns: minmax(0, 1fr);
        }
    }
}

.imageFrame {
    width: 100%;
    aspect-ratio: 1;
    border-radius: var(--el-border-radius-base);
    background: var(--el-fill-color-light);
    overflow: hidden;
}

.imageNotice {
    display: grid;
    place-items: center;
    color: var(--el-text-color-secondary);
}

.detailList {
    margin-top: var(--el-main-padding);
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: var(--el-main-padding);

    dt {
        font-size: 12px;
    }
}

.prompt {
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.spanAll {
    grid-column: 1 / -1;
}
</style>
