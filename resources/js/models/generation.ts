import loadJsonToClass from "@/models/utils/load-json-to-class";
import {type ModelObject} from "@/models/model-object";
import {ImageSize, ImageSizeFlagType} from "@/models/enums/image-size";
import {ImageQuality, ImageQualityFlagType} from "@/models/enums/image-quality";
import {GenerationStatus, GenerationStatusFlagType} from "@/models/enums/generation-status";
import {DateTime} from "luxon";
import coerceDate from "@/models/utils/coerce-date";
import { isArray, isString } from "lodash";
import {formatMoney} from "@/models/utils/formatters";

export interface IGeneration {
    id: string;
    prompt: string;
    size: ImageSizeFlagType;
    quality: ImageQualityFlagType;
    status: GenerationStatusFlagType | null;
    reference_images: Array<string>,
    expected_cost: string;
    max_cost: string;
    user_cost: string | null;
    usage: Record<string, string>;
    image_url: string | null;
    created_at: string;
    image_expired: boolean;
    started_at: string | null;
    completed_at: string | null;
    error_message: string | null;
    submission_retries: number;
    submission_delay_code: string | null;
}

export default class Generation implements ModelObject<IGeneration> {
    private _id: string = "";
    private _prompt: string = "";
    private _size: ImageSizeFlagType = (ImageSize.Square.value as ImageSizeFlagType);
    private _quality: ImageQualityFlagType = (ImageQuality.Medium.value as ImageQualityFlagType);
    private _status: GenerationStatusFlagType | null = null;
    private _referenceImages: Array<string> = [];
    private _expectedCost: string = "";
    private _maxCost: string = "";
    private _userCost: string | null = null;
    private _usage: Record<string, string> = {};
    private _imageUrl: string | null = null;
    private _createdAt:DateTime | null = null;
    private _imageExpired: boolean = false;
    private _startedAt: DateTime | null = null;
    private _completedAt: DateTime | null = null;
    private _errorMessage: string | null = null;
    private _submissionRetries: number = 0;
    private _submissionDelayCode: string | null = null;

    static fromJson(json: IGeneration): Generation {
        return loadJsonToClass(new this(), json, [
            "id",
            "prompt",
            "size",
            "quality",
            "status",
            "reference_images",
            "expected_cost",
            "max_cost",
            "user_cost",
            "usage",
            "image_url",
            "created_at",
            "image_expired",
            "started_at",
            "completed_at",
            "error_message",
            "submission_retries",
            "submission_delay_code"
        ]);
    }

    toJson(): IGeneration {
        return {
            id: this.id,
            prompt: this.prompt,
            size: this.size,
            quality: this.quality,
            status: this.status,
            reference_images: this.referenceImages,
            expected_cost: this.expectedCost,
            max_cost: this.maxCost,
            user_cost: this.userCost,
            usage: this.usage,
            image_url: this.imageUrl,
            created_at: this.createdAt?.toISO() ?? undefined,
            image_expired: this.imageExpired,
            started_at: this.startedAt?.toISO() ?? undefined,
            completed_at: this.completedAt?.toISO() ?? undefined,
            error_message: this.errorMessage,
            submission_retries: this.submissionRetries,
            submission_delay_code: this.submissionDelayCode
        } as IGeneration;
    }

    toJSON(): IGeneration {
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

    get prompt(): string {
        return this._prompt;
    }

    set prompt(value: string) {
        this._prompt = value;
    }

    get size(): ImageSizeFlagType {
        return this._size;
    }

    get sizeLabel(): string {
        return ImageSize.getLabelFromValue(this.size);
    }

    set size(value: ImageSizeFlagType) {
        this._size = value;
    }

    get quality(): ImageQualityFlagType {
        return this._quality;
    }

    get qualityLabel(): string {
        return ImageQuality.getLabelFromValue(this.quality);
    }

    set quality(value: ImageQualityFlagType) {
        this._quality = value;
    }

    get status(): GenerationStatusFlagType | null {
        return this._status;
    }

    get statusLabel(): string {
        if (this.status === null) {
            return "";
        }
        if (this.status === GenerationStatus.Queued.value && this.submissionRetries > 0) {
            return "Retrying";
        }
        return GenerationStatus.getLabelFromValue(this.status);
    }

    set status(value: GenerationStatusFlagType | null) {
        this._status = value;
    }

    get referenceImages(): Array<string> {
        return this._referenceImages;
    }

    set referenceImages(value: string | Array<string>) {
        if (isArray(value)) {
            this._referenceImages = value;
        }
        this.addReferenceImage(value as string);
    }

    set reference_images(value: string | Array<string>) {
        this.referenceImages = value;
    }

    addReferenceImage(value: string): this {
        this._referenceImages.push(value);
        return this;
    }

    removeReferenceImage(value: string): this {
        this.referenceImages = this.referenceImages.filter((v: string): boolean => v !== value);
        return this;
    }

    get expectedCost(): string {
        return this._expectedCost;
    }

    get formattedExpectedCost(): string {
        return formatMoney(this.expectedCost);
    }

    set expectedCost(value: string) {
        this._expectedCost = value;
    }

    set expected_cost(value: string) {
        this.expectedCost = value;
    }

    get maxCost(): string {
        return this._maxCost;
    }

    get formattedMaxCost(): string {
        return formatMoney(this.maxCost);
    }

    set maxCost(value: string) {
        this._maxCost = value;
    }

    set max_cost(value: string) {
        this.maxCost = value;
    }

    get userCost(): string | null {
        return this._userCost;
    }

    get formattedUserCost(): string {
        if (this.userCost === null) {
            return formatMoney("0.0000");
        }
        return formatMoney(this.userCost);
    }

    set userCost(value: string | null) {
        this._userCost = value;
    }

    set user_cost(value: string | null) {
        this.userCost = value;
    }

    get usage(): Record<string, string> {
        return this._usage;
    }

    set usage(value: Record<string, string>) {
        this._usage = value;
    }

    get imageUrl(): string | null {
        return this._imageUrl;
    }

    set imageUrl(value: string | null) {
        this._imageUrl = value;
    }

    set image_url(value: string | null) {
        this.imageUrl = value;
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

    get imageExpired(): boolean {
        return this._imageExpired;
    }

    set imageExpired(value: boolean) {
        this._imageExpired = !!value;
    }

    set image_expired(value: boolean) {
        this.imageExpired = value;
    }

    get startedAt(): DateTime | null {
        return this._startedAt;
    }

    set startedAt(value: Date | number | string | null) {
        this._startedAt = coerceDate(value);
    }

    set started_at(value: Date | number | string | null) {
        this.startedAt = value;
    }

    get completedAt(): DateTime | null {
        return this._completedAt;
    }

    set completedAt(value: Date | number | string | null) {
        this._completedAt = coerceDate(value);
    }

    set completed_at(value: Date | number | string | null) {
        this.completedAt = value;
    }

    get errorMessage(): string | null {
        return this._errorMessage;
    }

    set errorMessage(value: string | null) {
        this._errorMessage = value;
    }

    set error_message(value: string | null) {
        this.errorMessage = value;
    }

    get submissionRetries(): number {
        return this._submissionRetries;
    }

    set submissionRetries(value: number | string) {
        if (isString(value)) {
            this._submissionRetries = parseInt(value);
            return;
        }
        this._submissionRetries = value;
    }

    set submission_retries(value: number | string) {
        this.submissionRetries = value;
    }

    get submissionDelayCode(): string | null {
        return this._submissionDelayCode;
    }

    set submissionDelayCode(value: string | null) {
        this._submissionDelayCode = value;
    }

    set submission_delay_code(value: string | null) {
        this.submissionDelayCode = value;
    }

    get isFinished(): boolean {
        return this.status === GenerationStatus.Succeeded.value || this.status === GenerationStatus.Failed.value;
    }

    get statusTagType(): "primary" | "success" | "info" | "warning" | "danger" {
        switch (this.status) {
            case GenerationStatus.Processing.value:
                return "warning";
            case GenerationStatus.Succeeded.value:
                return "success";
            case GenerationStatus.Failed.value:
                return "danger";
            default:
                return "info";
        }
    }

    get aspectRatio(): string {
        return this.size.replace('x', ' / ');
    }

    get costMessage(): string {
        switch (this.status) {
            case GenerationStatus.Failed.value:
                return "No cost.";
            case GenerationStatus.Succeeded.value:
                return this.formattedUserCost;
            default:
                return `Estimated ${this.formattedExpectedCost} (up to ${this.formattedMaxCost})`;
        }
    }

    get isRetrying(): boolean {
        return this.status === GenerationStatus.Queued.value && this.submissionRetries > 0;
    }
}
