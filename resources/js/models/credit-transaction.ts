import loadJsonToClass from "@/models/utils/load-json-to-class";
import {type ModelObject} from "@/models/model-object";
import {CreditTransactionType, type CreditTransactionTypeFlagType} from "@/models/enums/credit-transaction-type";
import {DateTime} from "luxon";
import coerceDate from "@/models/utils/coerce-date";
import {formatMoney} from "@/models/utils/formatters";

export interface ICreditTransaction {
    id: string;
    generation_id: string | null;
    type: CreditTransactionTypeFlagType;
    amount: string;
    created_at: string;
    running_total: string | null;
}

export default class CreditTransaction implements ModelObject<ICreditTransaction> {
    private _id: string = "";
    private _generationId: string | null = null;
    private _type: CreditTransactionTypeFlagType = (CreditTransactionType.Charge.value as CreditTransactionTypeFlagType);
    private _amount: string = "";
    private _createdAt: DateTime | null = null;
    private _runningTotal: string | null = null;

    static fromJson(json: ICreditTransaction): CreditTransaction {
        return loadJsonToClass(new this(), json, [
            "id",
            "generation_id",
            "type",
            "amount",
            "created_at",
            "running_total"
        ]);
    }

    toJson(): ICreditTransaction {
        return {
            id: this.id,
            generation_id: this.generationId,
            type: this.type,
            amount: this.amount,
            created_at: this.createdAt?.toISO() ?? undefined,
            running_total: this.runningTotal
        } as ICreditTransaction;
    }

    toJSON(): ICreditTransaction {
        return this.toJson();
    }

    textIdentifier(): string {
        return "";
    }

    get id(): string {
        return this._id;
    }

    set id(value: string) {
        this._id = value;
    }

    get generationId(): string | null {
        return this._generationId;
    }

    set generationId(value: string | null) {
        this._generationId = value;
    }

    set generation_id(value: string | null) {
        this.generationId = value;
    }

    get type(): CreditTransactionTypeFlagType {
        return this._type;
    }

    set type(value: CreditTransactionTypeFlagType) {
        this._type = value;
    }

    get amount(): string {
        return this._amount;
    }

    get formattedAmount(): string {
        return formatMoney(this.amount);
    }

    set amount(value: string) {
        this._amount = value;
    }

    get createdAt(): DateTime | null {
        return this._createdAt;
    }

    set createdAt(value: Date | number | string | null) {
        this._createdAt = coerceDate(value);
    }

    set created_at(value: Date | number | string | null) {
        this.createdAt = value;
    }

    get runningTotal(): string | null {
        return this._runningTotal;
    }

    get formattedRunningTotal(): string {
        if (this.runningTotal === null) {
            return formatMoney("0.0000");
        }
        return formatMoney(this.runningTotal);
    }

    set runningTotal(value: string | null) {
        this._runningTotal = value;
    }

    set running_total(value: string | null) {
        this.runningTotal = value;
    }
}
