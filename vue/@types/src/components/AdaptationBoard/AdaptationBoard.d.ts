import { ETargetContext, EOperators, ERuleActor, IRule, IRuleCondition, EActionType, EActionCategory, EActionAugmentation, ETiming } from '@/tsc/rules';
import 'vue-multiselect/dist/vue-multiselect.min.css';
declare const _default: import("vue").DefineComponent<{}, {}, {
    selected: null;
    rulesLoaded: boolean;
    contextFilter: string;
    executions: any[];
    chosenTimeRangeFilter: any;
    show: boolean;
}, {
    operators(): typeof EOperators;
    action_target_context(): typeof ETargetContext;
    action_actors(): typeof ERuleActor;
    action_type(): typeof EActionType;
    action_category(): typeof EActionCategory;
    action_augmentation(): EActionAugmentation[];
    action_timing(): typeof ETiming;
    ruleInFilter(): IRule[];
    advancedActionOptions(id: number): Boolean;
    conditionsKeys(): string[];
    timeRangeFilterExecutions(): {
        name: string;
        value: any;
    }[];
    getAllCourses: import("vuex").ActionMethod;
}, {
    fetchAllRuleExecutions(): void;
    getExecutionCount(id: number): number;
    getConditionValue: (condition: IRuleCondition) => any;
    convertTimestampToDate: (timestamp: number) => string;
    fetchRules: () => Promise<void>;
    editRule(id: number): void;
    setCourseId(event: any): void;
    getCourseId: import("vuex").Computed;
    getCourses: import("vuex").Computed;
}, import("vue").ComponentOptionsMixin, import("vue").ComponentOptionsMixin, {}, string, import("vue").PublicProps, Readonly<{}> & Readonly<{}>, {}, {}, {
    Multiselect: import("vue").DefineComponent<import("vue-multiselect").ComponentProps, {}, {}, {}, {
        activate(): void;
        deactivate(): void;
    }, import("vue").DefineComponent<import("vue-multiselect").MultiselectMixinProps> | import("vue").DefineComponent<import("vue-multiselect").PointerMixinProps>>;
}, {}, string, import("vue").ComponentProvideOptions, true, {}, any>;
export default _default;
//# sourceMappingURL=../../../../@maps/src/components/AdaptationBoard/AdaptationBoard.d.ts.map