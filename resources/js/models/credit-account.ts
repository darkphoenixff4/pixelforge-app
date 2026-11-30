import loadJsonToClass from "@/models/utils/load-json-to-class";
import { formatMoney } from "@/models/utils/formatters";
import {type ModelObject} from "@/models/model-object";

export interface ICreditAccount {
    balance: string;
    held: string;
    available: string;
}

export default class CreditAccount implements ModelObject<ICreditAccount> {
    private _balance: string = "";
    private _held: string = "";
    private _available: string = "";

    static fromJson(json: ICreditAccount): CreditAccount {
        return loadJsonToClass(new this(), json, [
            "balance",
            "held",
            "available"
        ]);
    }

    toJson(): ICreditAccount {
        return {
            balance: this.balance,
            held: this.held,
            available: this.available
        } as ICreditAccount;
    }

    toJSON(): ICreditAccount {
        return this.toJson();
    }

    textIdentifier(): string {
        return "";
    }

    get balance(): string {
        return this._balance;
    }

    get formattedBalance(): string {
        return formatMoney(this.balance);
    }

    set balance(value: string) {
        this._balance = value;
    }

    get held(): string {
        return this._held;
    }

    get formattedHeld(): string {
        return formatMoney(this.held);
    }

    set held(value: string) {
        this._held = value;
    }

    get available(): string {
        return this._available;
    }

    get formattedAvailable(): string {
        return formatMoney(this.available);
    }

    set available(value: string) {
        this._available = value;
    }
}
