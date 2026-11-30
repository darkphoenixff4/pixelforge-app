<template>
    <section :class="$style.mainSection">
        <el-card>
            <el-descriptions title="Current Balance" :column="1" label-width="40%">
                <el-descriptions-item label="Available">{{ account.formattedAvailable }}</el-descriptions-item>
                <el-descriptions-item label="Balance">{{ account.formattedBalance }}</el-descriptions-item>
                <el-descriptions-item label="Held">{{ account.formattedHeld }}</el-descriptions-item>
            </el-descriptions>
        </el-card>
        <el-card>
            <template #header>
                Buy Credits
            </template>
            <extended-form :form="form" :rules="rules" :action="store()">
                <input-type field="amount" label="Purchase Amount">
                    <template #default="{ value, setValue }">
                        <el-radio-group
                            :model-value="value"
                            @update:modelValue="setValue">
                            <el-radio :value="5">$5</el-radio>
                            <el-radio :value="10">$10</el-radio>
                            <el-radio :value="25">$25</el-radio>
                        </el-radio-group>
                    </template>
                </input-type>
            </extended-form>
        </el-card>

        <el-card :class="$style.historyTable">
            <template #header>
                <div :class="$style.cardHeader">
                    <span>Credit History</span>
                    <el-select :model-value="view" @update:model-value="changeView" style="width: 140px">
                        <el-option v-for="item in views" :key="item.value" :label="item.title" :value="item.value"/>
                    </el-select>
                </div>
            </template>
            <el-table
                :data="ledger.data" stripe style="width: 100%"
                :default-sort="{ prop: 'createdAt', order: 'descending' }"
                v-loading="loadingPage">
                <el-table-column prop="id" label="ID"></el-table-column>
                <el-table-column label="Type">
                    <template #default="scope">
                        {{ CreditTransactionType.getLabelFromValue(scope.row.type) }}
                    </template>
                </el-table-column>
                <el-table-column prop="formattedAmount" label="Amount"></el-table-column>
                <el-table-column prop="formattedRunningTotal" label="Total"></el-table-column>
                <el-table-column label="Created At">
                    <template #default="scope">
                        {{ scope.row.createdAt.toLocaleString(DateTime.DATETIME_MED) }}
                    </template>
                </el-table-column>
            </el-table>

            <el-pagination
                layout="prev, pager, next"
                hide-on-single-page
                :current-page="ledger.meta.current_page"
                :page-size="ledger.meta.per_page"
                :total="ledger.meta.total"
                @current-change="goToPage"
            />
        </el-card>
    </section>
</template>

<script setup lang="ts">
import {ref, computed} from "vue";
import {ModelCollection, convertCollection} from "@/models/model-object";
import CreditAccount, {type ICreditAccount} from "@/models/credit-account";
import CreditTransaction, {type ICreditTransaction} from "@/models/credit-transaction";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import {z} from "zod";
import {router, useForm} from "@inertiajs/vue3";
import {index, store} from "@/actions/App/Http/Controllers/CreditController";
import InputType from "@/components/forms/InputType.vue";
import {DateTime} from "luxon";
import {CreditTransactionType} from "@/models/enums/credit-transaction-type";
import {type LedgerViewFlagType} from "@/models/enums/ledger-view";
import {DropdownList} from "@/types";

const props = defineProps<{
    credits: ICreditAccount,
    transactions: ModelCollection<ICreditTransaction>,
    view: LedgerViewFlagType,
    views: DropdownList;
}>();

const account = computed(() => CreditAccount.fromJson(props.credits));
const ledger = computed(() => convertCollection(CreditTransaction, props.transactions));

const form = useForm({
    amount: 5
});
const rules = z.object({
    amount: z.literal([5, 10, 25])
});

const visitLedger = (query: { view: LedgerViewFlagType; page?: number }) =>
    router.visit(index({query}), {
        only: ["transactions", "view"],
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            loadingPage.value = true;
        },
        onFinish: () => {
            loadingPage.value = false;
        }
    });


const loadingPage = ref(false);
const changeView = (view: LedgerViewFlagType) => visitLedger({view})
const goToPage = (page: number) => visitLedger({view: props.view, page});
</script>

<style module>
.mainSection {
    width: min(var(--site-width), 100%);
    margin-inline: auto;
    display: grid;
    grid-template-columns: minmax(0, 3fr) minmax(0, 7fr);
    gap: var(--el-main-padding);

    @media (width < 700px) {
        & {
            grid-template-columns: 1fr;
        }
    }
}

.historyTable {
    grid-column: 1 / span 2;
}

.cardHeader {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
</style>
