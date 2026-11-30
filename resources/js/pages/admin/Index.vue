<template>
    <section :class="$style.mainSection">
        <el-card>
            <template #header>
                Usage by Day and User
            </template>
            <el-table
                :data="generations.data" stripe style="width: 100%"
                show-summary :summary-method="summary">
                <el-table-column prop="day" label="Day">
                    <template #header>
                        <el-tooltip content="Days are UTC, matching Pixelforge's billing.">
                            <span>Day</span>
                        </el-tooltip>
                    </template>
                    <template #default="scope">
                        <el-tooltip content="Days are UTC, matching Pixelforge's billing.">
                            <span>{{ DateTime.fromISO(scope.row.day).toLocaleString(DateTime.DATE_MED) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column prop="user" label="User">
                    <template #default="scope">
                        <el-tooltip :content="scope.row.user.email">
                            <span>{{ scope.row.user.name }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column align="right" prop="generations" label="Generations"></el-table-column>
                <el-table-column align="right" prop="charged" label="Charged">
                    <template #default="scope">
                        <el-tooltip :content="formatMoneyExact(scope.row.charged)">
                            <span>{{ formatMoney(scope.row.charged) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column align="right" prop="provider_total" label="Provider Cost">
                    <template #default="scope">
                        <el-tooltip :content="formatMoneyExact(scope.row.provider_total)">
                            <span>{{ formatMoney(scope.row.provider_total) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column align="right" prop="profit" label="Profit">
                    <template #default="scope">
                        <el-tooltip :content="formatMoneyExact(scope.row.profit)">
                            <span>{{ formatMoney(scope.row.profit) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <template #empty>
                    <el-empty description="No generations have succeeded in the last 30 days"></el-empty>
                </template>
            </el-table>
        </el-card>
        <el-card>
            <template #header>
                Reconciliation
            </template>
            <el-alert v-if="reconciliation === null" type="warning" :closable="false"
                      title="Pixelforge's usage report couldn't be loaded, so this comparison is unavailable right now."/>
            <el-table
                v-else
                :data="reconciliation" stripe style="width: 100%">
                <el-table-column prop="day" label="Day">
                    <template #header>
                        <el-tooltip content="Days are UTC, matching Pixelforge's billing.">
                            <span>Day</span>
                        </el-tooltip>
                    </template>
                    <template #default="scope">
                        <el-tooltip content="Days are UTC, matching Pixelforge's billing.">
                            <span>{{ DateTime.fromISO(scope.row.day).toLocaleString(DateTime.DATE_MED) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column align="right" prop="ours" label="Ours">
                    <template #default="scope">
                        <el-tooltip :content="formatMoneyExact(scope.row.ours)">
                            <span>{{ formatMoney(scope.row.ours) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column align="right" prop="pixelforge" label="Pixelforge">
                    <template #default="scope">
                        <el-tooltip :content="formatMoneyExact(scope.row.pixelforge)">
                            <span>{{ formatMoney(scope.row.pixelforge) }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column align="right" prop="difference" label="Pixelforge - Ours">
                    <template #default="scope">
                        {{ formatMoneyExact(scope.row.difference) }}
                    </template>
                </el-table-column>
                <el-table-column label="" width="60" align="center">
                    <template #default="scope">
                        <el-tag v-if="scope.row.matches" type="success">✓</el-tag>
                        <el-tag v-else type="danger">Δ</el-tag>
                    </template>
                </el-table-column>
            </el-table>
        </el-card>
        <el-card>
            <template #header>
                Waiting on Pixelforge
            </template>
            <p>Pixelforge may already have billed these, so they can explain a difference for today.</p>
            <el-table
                :data="unreconciled" stripe style="width: 100%">
                <el-table-column prop="provider_id" label="Provider ID"></el-table-column>
                <el-table-column prop="user" label="User">
                    <template #default="scope">
                        <el-tooltip :content="scope.row.user.email">
                            <span>{{ scope.row.user.name }}</span>
                        </el-tooltip>
                    </template>
                </el-table-column>
                <el-table-column prop="status" label="Status">
                    <template #default="scope">
                        {{ GenerationStatus.getLabelFromValue(scope.row.status) }}
                    </template>
                </el-table-column>
                <el-table-column prop="submitted_at" label="Submitted At">
                    <template #default="scope">
                        {{ DateTime.fromISO(scope.row.submitted_at).toLocaleString(DateTime.DATETIME_MED) }}
                    </template>
                </el-table-column>
                <el-table-column prop="started_at" label="Started At">
                    <template #default="scope">
                        {{ scope.row.started_at === null ? '' : DateTime.fromISO(scope.row.started_at).toLocaleString(DateTime.DATETIME_MED) }}
                    </template>
                </el-table-column>
                <template #empty>
                    <el-empty description="Every submitted generation has finished."></el-empty>
                </template>
            </el-table>
        </el-card>
    </section>
</template>

<script setup lang="ts">
import {formatMoney, formatMoneyExact} from "@/models/utils/formatters";
import {DateTime} from "luxon";
import {GenerationStatus, GenerationStatusFlagType} from "@/models/enums/generation-status";

interface AdminReportRow {
    day: string;
    user: {
        id: number;
        name: string;
        email: string;
    };
    generations: number;
    charged: string;
    provider_total: string;
    profit: string;
}

type AdminReportTotalsRow = {
    generations: number;
    charged: string;
    provider_total: string;
    profit: string;
};

interface ReconciliationRow {
    day: string;
    ours: string;
    pixelforge: string;
    difference: string;
    matches: boolean;
}

type UnreconciledRow = {
    id: string;
    provider_id: string;
    status: GenerationStatusFlagType;
    user: {
        id: number;
        name: string;
        email: string;
    };
    submitted_at: string | null;
    started_at: string | null;
};

const props = defineProps<{
    generations: { data: Array<AdminReportRow> },
    generationTotals: AdminReportTotalsRow,
    reconciliation: Array<ReconciliationRow> | null,
    unreconciled: Array<UnreconciledRow>
}>();
const summary = () => [
    "Total (30 days)",
    "",
    props.generationTotals.generations,
    formatMoney(props.generationTotals.charged),
    formatMoney(props.generationTotals.provider_total),
    formatMoney(props.generationTotals.profit)
];

</script>

<style module>
.mainSection {
    width: min(var(--site-width), 100%);
    margin-inline: auto;
    display: grid;
    row-gap: var(--el-main-padding);
}
</style>
