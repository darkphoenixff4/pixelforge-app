import loadJsonToClass from "@/models/utils/load-json-to-class";
import {type ModelObject} from "@/models/model-object";

export interface IUser {

}

export default class User implements ModelObject<IUser> {

    static fromJson(json: IUser): User {
        return loadJsonToClass(new this(), json, [

        ]);
    }

    toJson(): IUser {
        return {

        } as IUser;
    }

    toJSON(): IUser {
        return this.toJson();
    }

    textIdentifier(): string {
        return "";
    }
}
