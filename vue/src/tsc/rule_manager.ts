/**
 *
 * @author Niels Seidel <niels.seidel@fernuni-hagen.de>
 * @version 1.0-20200409
 * @description Manages the rules and the fulfillment of their conditions and execution of the related actions.
 *
 * TODO
 * - handle user reaction on rule presentation
 * - delayed rule execution
 * - reinforcement learning
 * -
 */

import { ILearnerModel } from "./learner_model_manager";
import {
  Rules,
  IRule,
  IRuleCondition,
  IRuleAction,
  EActionAugmentation,
  EOperators,
  //ESourceContext,
  ETargetContext,
  ETiming,
  ERuleActor,
  EActionType,
  EActionCategory,
} from "./rules";
import { Modal, IModalConfig, EModalSize } from "./actor_bs_modal";
import { HtmlPrompt, IHtmlPromptConfig } from "./actor_js_html_prompt";
import { StoredPrompt, IStoredPromptConfig } from "./actor_stored_prompt";
import { Alert } from "./actor_js_alert";
import { StyleHandler } from "./actor_style";
import { uniqid } from "./core_helper";
import { DOMVPTracker } from "./sensor_viewport";
import { getTabID } from "./sensor_tab";
import { sensor_idle } from "./sensor_idle";

import Communication from "../../scripts/communication";
//import { IndexedDB } from './core_indexeddb'; // replace by dexie
//import { JSONPath } from "jsonpath-plus";
//import { JSONPath } from "jsonpath/lib";

/**
 * RuleManger checks rule conditions and mangages the subsequent rule actions by considering context variables
 */
export class RuleManager {
  public static lm: ILearnerModel;
  public static course_id: number;
  public static wwwroot: string;

  public actionQueue: IRuleAction[];
  private rules: IRule[] = [];
  //private sourceContext: ESourceContext;
  private targetContext: ETargetContext;
  private moodleInstanceID: number | string;
  private browserTabID: string;
  public activeActors: Array<object>;

  constructor(lm: ILearnerModel, course_id: number, wwwroot: string) {
    const production_mode = false;
    if (production_mode) {
      console.log = function () {};
    }
    RuleManager.lm = lm;
    RuleManager.course_id = course_id;
    RuleManager.wwwroot = wwwroot;
    this.actionQueue = [];
    //this.sourceContext:ESourceContext;
    this.targetContext = this._determineTargetContext();
    this.moodleInstanceID = this._determineURLParameters("id");
    this.browserTabID = getTabID();
    this.activeActors = [];
    console.log(
      "ARI::current context:",
      //this.sourceContext,
      this.targetContext,
      this.moodleInstanceID,
      this.browserTabID
    );

    // reset existing (stored) rules in order to update their status later on
    this.resetStoredPrompts();

    // initial rule as an example, only for testing
    // later on the set of rules could be filtered by the current moodleContext
    // this.rules used to be assigned synchronously from getAll(), which
    // returned before the get_rules webservice call had resolved — it worked
    // by accident only because getAll() returned the same array object that
    // loadRules() kept pushing into, and the setTimeout below happened to give
    // that request enough time to land before _checkRules() ever read it.
    new Rules(RuleManager.course_id).getAll().then((rules) => {
      this.rules = rules;

      // FIXME: locale-plugins load before course-format plugins. If we do not wait some seconds the prompts cannot be attached to DOM elements.
      setTimeout(() => {
        this._checkRules();
      }, 500);
    });
  }

  /**
           * Should this become a sensor of its own?
           * /login/index.php ... Login Page
              / ... home page
              /user/profile.php?id=4
              /user/index.php?id=5 ... user overview
              /course/view.php?id=5
              /mod/page/view.php?id=248 ... longpage
              /mod/assign/view.php?id=249 ... EA
              /mod/quiz/view.php?id=259 ... self-assessment
              https://aple.fernuni-hagen.de/mod/quiz/attempt.php?attempt=7753&cmid=259 ... start of a quiz
              https://aple.fernuni-hagen.de/mod/quiz/summary.php?attempt=7753&cmid=259 ... after entering solution
              https://aple.fernuni-hagen.de/mod/quiz/review.php?attempt=7753&cmid=259 ... after submission
           */
  private _determineTargetContext(): ETargetContext {
    let path = window.location.pathname;
    path = path.replace("/moodle311", "").replace("/moodle", ""); // FIXME: bad fix for my local installation
    path = path.split("#")[0]; // cut-off DOM paths and vue router routes
    path =
      path.charAt(path.length - 1) === "/"
        ? path.substring(0, path.length - 1)
        : path; // remove trailling slash
    console.log("ARI::moodle context path: ", path);
    switch (path) {
      case "/login/index.php":
        return ETargetContext.LOGIN_PAGE;
      case "/":
        return ETargetContext.HOME_PAGE;
      case "/user/profile.php":
        return ETargetContext.PROFILE_PAGE;
      case "/user/index.php":
        return ETargetContext.COURSE_PARTICIPANTS;
      case "/course/view.php":
        return ETargetContext.COURSE_OVERVIEW_PAGE;
      case "/mod/page/view.php":
        return ETargetContext.MOD_PAGE;
      case "/mod/longpage/view.php":
        return ETargetContext.MOD_LONGPAGE;
      case "/mod/assign/view.php":
        return ETargetContext.MOD_ASSIGNMENT;
      case "/mod/newsmod/view.php":
        return ETargetContext.MOD_NEWSMOD;
      case "/mod/quiz/view.php":
        return ETargetContext.MOD_QUIZ;
      case "/mod/quiz/attempt.php":
        return ETargetContext.MOD_QUIZ_ATTEMPT;
      case "/mod/quiz/summary.php":
        return ETargetContext.MOD_QUIZ_SUMMARY;
      case "/mod/quiz/review.php":
        return ETargetContext.MOD_QUIZ_REVIEW;
      case "/mod/safran/view.php":
        return ETargetContext.MOD_SAFRAN_REVIEW;
      case "/local/ari/index.php":
        return ETargetContext.TEST;
      case "/local/ari":
        return ETargetContext.TEST;
    }
    return ETargetContext.UNKNOWN;
  }

  /**
   * Determines whether a given URL parameter exists and returns its value.
   * @param param
   */
  private _determineURLParameters(param: string): string | number {
    // let params = <any>{};
    let parser = document.createElement("a");
    parser.href = window.location.href;
    var query = parser.search.substring(1);
    var vars = query.split("&");
    for (var i = 0; i < vars.length; i++) {
      var pair = vars[i].split("=");
      if (pair[0] === param) {
        return decodeURIComponent(pair[1]);
      }
    }
    return -1;
  }

  /**
   * Iterates over all rules in order to check whether their condistions are fulfilled.
   * If all conditions are met the rule actions are pushed to the ruleActionQueue.
   */
  private _checkRules(): void {
    console.log(
      "ARI::Check rules against the Learner Model",
      this.rules,
      RuleManager.lm
    );
    for (var i = 0; i < this.rules.length; i++) {
      let results: object = this.evaluateConditions(
        this.rules[i].Condition,
        this.rules[i].is_per_section_rule
      );
      //console.log("ARI::--check individual rules: ", this.rules[i].title, results);
      for (let section in results) {
        if (results[section] == true) {
          // inject section to actions
          let action = this.rules[i].Action;
          for (let i in action) {
            action[i].section = section;
          }
          this._addToActionQueue(action);
        }
      }

      if (this.rules[i].id) {
        // Update DB that the rule condition has been fullfilled for the current user
        Communication.webservice("set_rule_execution", {
          data: {
            rule_id: this.rules[i].id,
            course_id: RuleManager.course_id,
            status: results ? "condition_met" : "condition_not_met",
          },
        })
          //.then((response) => {//console.log("RESPONSE", response);})
          .catch((error) => {
            console.error("Error@rule_manager/set_rule_execution: ", error);
          });
      }
    }
  }

  /**
   *
   * @param context
   * @param key
   */
  public getLearnerModelKey(
    context: string,
    key: string,
    section: string = ""
  ): any {
    let result = "";
    if (RuleManager.lm[context] != null) {
      if (
        section != "" &&
        RuleManager.lm[context].sections[section][key] != null
      ) {
        result = RuleManager.lm[context].sections[section][key];
      } else if (RuleManager.lm[context][key] != null) {
        result = RuleManager.lm[context][key];
      }
    }
    // @ts-ignore
    return result;
  }

  /**
   * Evaluate a single condition's own comparison, given the learner-model value
   * (mkey) it reads from. Returns just that condition's truth value — the
   * caller is responsible for combining multiple conditions (see
   * evaluateConditions()).
   * @param mkey The learner-model value the condition reads.
   * @param condition
   */
  private _evaluateSingleCondition(mkey: any, condition: IRuleCondition): boolean {
    switch (condition.operator) {
      // numeric operators
      case EOperators.Equal:
        return mkey === condition.value;
      case EOperators.Modolo:
        // "mkey is a multiple of condition.value", e.g. number_of_sessions % 5
        // === 0 to fire every 5th session. (The previous implementation took
        // the modulo of the running AND-accumulator instead of mkey itself,
        // which made this operator meaningless regardless of the bug below.)
        return typeof mkey === "number" && condition.value !== 0 && mkey % condition.value === 0;
      case EOperators.Greater:
        return typeof mkey === "number" && mkey > condition.value;
      case EOperators.GreaterEqual:
        return typeof mkey === "number" && mkey >= condition.value;
      case EOperators.Smaller:
        return typeof mkey === "number" && mkey < condition.value;
      case EOperators.SmallerEqual:
        return typeof mkey === "number" && mkey <= condition.value;

      // string/collection operators
      case EOperators.Contains:
        if (typeof mkey === "string") {
          return mkey.includes(String(condition.value));
        }
        if (Array.isArray(mkey)) {
          return mkey.indexOf(condition.value) !== -1;
        }
        return false;
      case EOperators.Has:
        // has child element
        if (typeof mkey === "object" && mkey !== null) {
          for (let i in mkey) {
            if (mkey[i] == condition.value) {
              return true;
            }
          }
        }
        return false;
      case EOperators.Similar:
        // TODO: text similarity, e.g. Levenshtein distance — not implemented.
        return false;

      // time operators — mkey is a unix timestamp in *seconds* (matching
      // PHP's time()), condition.value is a number of days. Uses the absolute
      // distance so this works for both past (e.g. "last active") and future
      // (e.g. "due date") timestamps — otherwise an upcoming deadline several
      // weeks out has a *negative* raw difference, which is always < any
      // positive threshold and would wrongly match "distance < N".
      case EOperators.DaysDistanceGreaterThan:
      case EOperators.DaysDistanceSmallerThan: {
        if (typeof mkey !== "number" || mkey <= 0) {
          return false;
        }
        const diffDays = Math.abs(Date.now() / 1000 - mkey) / 86400;
        return condition.operator === EOperators.DaysDistanceGreaterThan
          ? diffDays > condition.value
          : diffDays < condition.value;
      }

      // TODO: sum-based operators need a defined aggregation rule (sum over
      // which dimension?) that was never specified — not implemented.
      case EOperators.SumSmaller:
      case EOperators.SumRecursiveSmaller:
      case EOperators.SumGreater:
      case EOperators.SumRecursiveGreater:
      default:
        return false;
    }
  }

  /**
   * Evaluate each condition of a rule considering the data stored in the learner model
   * @param cons
   */
  public evaluateConditions(
    cons: IRuleCondition[],
    is_per_section_rule: boolean = true
  ): object {
    console.log("ARI::evaluate rule conditions", is_per_section_rule);
    let sections = ["main"];
    if (is_per_section_rule == true) {
      // get all section
      for (var i = 0; i < cons.length; i++) {
        let condition = cons[i];
        // FIXME: add rubric in the LM about all existing sections
        if (RuleManager.lm[condition.source_context] == undefined) {
          console.warn(
            "ARI::source_context undefined at evaluateConditions.",
            condition.source_context
          );
          continue;
        }
        if (RuleManager.lm[condition.source_context].sections != null) {
          console.log(
            "ARICU-section: ",
            i,
            RuleManager.lm[condition.source_context].sections
          );
          sections = sections.concat(
            Object.keys(RuleManager.lm[condition.source_context].sections)
          );
        }
      }
      console.log("ARICU-sections: ", sections);
    }
    // iterate over all sections
    let result = {};
    for (var j = 0; j < sections.length; j++) {
      // AND-accumulator across this rule's conditions for this section —
      // starts true (the identity element for AND) so the first condition's
      // own truth value is what actually carries through.
      result[sections[j]] = true;
      for (var i = 0; i < cons.length; i++) {
        let condition = cons[i];
        let mkey = this.getLearnerModelKey(
          condition.source_context,
          condition.key,
          sections[j] == "main" ? "" : sections[j]
        );
        result[sections[j]] = result[sections[j]] && this._evaluateSingleCondition(mkey, condition);
      }
    }
    console.log("ARI::rule conditions result: ", result);
    return result;
  }

  /**
   * Pushes IRuleAction to the actionQueue.
   * @param action (IRuleAction)
   */
  private _addToActionQueue(actions: IRuleAction[]): void {
    for (let i = 0; i < actions.length; i++) {
      this.actionQueue.push(actions[i]);
    }
    console.log("ARI::ActionQueue length: ", this.actionQueue);
    this._processActionQueue();
  }

  /**
   *
   */
  private _processActionQueue(): void {
    let _this = this;
    // filter by current location/page
    let localActions: IRuleAction[] = this.actionQueue.filter(function (d) {
      return d.target_context === _this.targetContext;
    });
    //let localActions: IRuleAction[] = this.actionQueue;
    // TODO: exclude rule actions that are not related to the current course

    // TODO: consider the action timing

    // execute
    for (var i = 0; i < localActions.length; i++) {
      let tmpLocalAction = localActions[i];
      if (!tmpLocalAction) {
        new Error("No local action found in loop.");
      }
      if (
        tmpLocalAction.timing === ETiming.WHEN_VISIBLE &&
        tmpLocalAction.viewport_selector !== undefined
      ) {
        new DOMVPTracker(tmpLocalAction.viewport_selector, 0)
          .get()
          .then((resolve) => {
            console.log("ARI::DOMVPTracker ", tmpLocalAction, resolve);
            RuleManager._executeAction(tmpLocalAction);
          });
      } else if (
        tmpLocalAction.timing === ETiming.WHEN_IDLE &&
        tmpLocalAction.delay !== undefined
      ) {
        //this._callWhenIdle(tmpLocalAction, tmpLocalAction.delay)
        sensor_idle(
          RuleManager._executeAction,
          tmpLocalAction,
          tmpLocalAction.delay
        );
      } else {
        // === ETiming.NOW
        RuleManager._executeAction(tmpLocalAction);
      }
    }
  }

  /**
   *
   * @param tmp
   */
  public static _executeAction(tmp: IRuleAction): void {
    //if (tmp.repetitions < 1) { return; }
    // mixin augmentations to preprocess the output text, e.g. to include links
    tmp.augmentations = [];
    tmp.augmentations[0] = EActionAugmentation.USER_DATA; // for testing
    tmp.augmentations[1] = EActionAugmentation.LEARNER_MODEL;
    tmp.augmentations[2] = EActionAugmentation.RELATED_RESOURCE;
    // TODO: add augmentation for course unit/section name
    if (tmp.augmentations.length > 0) {
      tmp.action_text = this.processAugmentation(
        tmp.augmentations,
        tmp.action_text
      );
    }
    //let _this = this;
    switch (tmp.actor) {
      case ERuleActor.StoredPrompt:
        console.log("ARI::Execute StoredPrompt", tmp.action_text);
        RuleManager.initiateActorStoredPrompt(
          tmp.id,
          tmp.section,
          tmp.type,
          tmp.category,
          tmp.action_title,
          tmp.action_text
        );
        break;
      case ERuleActor.HtmlPrompt:
        console.log("Execute HhtmlPrompt", tmp.action_text);
        let res: boolean = RuleManager.initiateActorHtmlPrompt(
          tmp.dom_content_selector || "body",
          tmp.action_text,
          tmp.dom_indicator_selector || "body"
        );
        if (res == false) {
          tmp.repetitions++;
        }
        break;
      case ERuleActor.Alert:
        console.log("Execute ALERT", tmp.action_text);
        RuleManager.initiateActorAlert(tmp.action_text);
        break;
      case ERuleActor.Modal:
        console.log("Execute MODAL", tmp.action_text);
        RuleManager.initiateActorModal("Hinweis", tmp.action_text);
        break;
      case ERuleActor.Style:
        //console.log('Execute STYLE', tmp.action_text);
        RuleManager.initiateActorStyle(tmp.dom_content_selector || "");
        break;
      default:
        new Error("Undefined rule action executed.");
    }
    tmp.repetitions--;
  }

  /**
   * Process the assignes augmentation types to inject parameters into the action prompt or message presented to the student
   */
  public static processAugmentation(
    augmentations: EActionAugmentation[],
    text: string
  ): string {
    for (let i = 0; i < augmentations.length; i++) {
      switch (augmentations[i]) {
        case EActionAugmentation.USER_DATA:
          // Include standard variables about the user
          const allowed_user_keys = ["user.firstname", "user.lastname"];
          const user_values = {
            // @FIXME load data from DB
            "user.firstname": "Hans",
            "user.lastname": "Meyer",
          };
          for (let key = 0; key < allowed_user_keys.length; key = key + 1) {
            let ree = "{" + allowed_user_keys[key] + "}";
            let re = new RegExp(ree, "gi");
            text = text.replace(re, user_values[allowed_user_keys[key]]);
          }
          break;
        case EActionAugmentation.LEARNER_MODEL:
          // Include values from LM, e.g. You've achived {lm.mod_assign.total_scores} so fare.
          let allowed_lm_keys: string[] = RuleManager.getNestedKeys(
            RuleManager.lm,
            "lm"
          );
          for (let key = 0; key < allowed_lm_keys.length; key = key + 1) {
            let ree = "{" + allowed_lm_keys[key] + "}";
            let re = new RegExp(ree, "gi");
            if (allowed_lm_keys[key] != null) {
              let lm_value = allowed_lm_keys[key].split(".");
              if (lm_value.length == 2) {
                text = text.replace(re, RuleManager.lm[lm_value[1]]);
              } else if (lm_value.length == 3) {
                text = text.replace(
                  re,
                  RuleManager.lm[lm_value[1]][lm_value[2]]
                );
              }
            }
          }
          break;

        case EActionAugmentation.REFLECTION_TASK:
          // TODO also link to longpage werbevideo
          break;
        case EActionAugmentation.RELATED_RESOURCE:
          // @TODO implemente the listed content relations
          // Include ressources related to the one in the condition: So fare, you've achieved only a low scores in the assignement tasks. We recommend you to try the following self assessments first: {related.mod_safran}
          const allowed_rel_resource_keys: string[] = [
            "rec.safran-like-completed-assignments", // vertiefe Wissen mit SA, die ähnlich zu den bereits bearbeiteten EAs sind
            "rec.safran-like-not-completed-assignments", // bearbeite SA, die ähnlich zu den noch nicht bearbeiteten EA sind.
            // "rec.safran-like-longpage-section-XX",

            "rec.quiz-like-longpage", // Quiz-Aufgaben zu den bereits gelesenen Abschnitten
            // "rec.quiz-like-completed-assignments",
            // "rec.quiz-like-not-completed-assignments",
            // "rec.quiz-like-not-completed-safran",
            // "rec.quiz-like-completed-safran",

            "rec.all-longpage-of-course-unit", // alle Longpages (i.d.R. Link zur Longpage)
            // "rec.all-safran-of-course-unit",
            // "rec.all-assignments-of-course-unit",
            // "rec.all-quizz-of-course-unit",

            "rec.not-completed-safran", // noch nicht bearbeitetet SA
            // "rec.not-completed-assignments",
            // "rec.not-completed-longpage", // longpages that have not been read completly

            "rec.simpler-safran-then-already-completed", // leichtere SA Aufgabe, als die bisher bearbeiteten
            // "rec.simpler-assignments-then-already-completed",
            // "rec.simpler-quiz-then-already-completed",
          ];
          // get all rec-tags from text
          let request_array: object[] = [];
          let req = {};
          // iterate over the allowed resource keys and create a request array
          for (
            let key = 0;
            key < allowed_rel_resource_keys.length;
            key = key + 1
          ) {
            let ree = "{" + allowed_rel_resource_keys[key] + "}";
            let re = new RegExp(ree, "gi");
            if (text.match(re)) {
              switch (allowed_rel_resource_keys[key]) {
                case "rec.safran-like-completed-assignments":
                  req = {
                    input_component: "mod_assign",
                    input_condition: "completed", // new | completed | ...
                    input_instance_id: 0,
                    input_component_section: 0,
                    output_component: "mod_safran",
                    number_of_results: 3,
                  };
                  break;
                case "rec.safran-like-not-completed-assignments":
                  req = {
                    input_component: "mod_assign",
                    input_condition: "completed", // new | completed | ...
                    input_instance_id: 0,
                    input_component_section: 0,
                    output_component: "mod_safran",
                    number_of_results: 3,
                  };
                  break;
                case "rec.all-longpage":
                  req = {
                    input_component: "mod_assign",
                    input_condition: "completed", // new | completed | ...
                    input_instance_id: 0,
                    input_component_section: 0,
                    output_component: "mod_safran",
                    number_of_results: 3,
                  };
                  break;
                case "rec.not-completed-safran":
                  req = {
                    input_component: "mod_assign",
                    input_condition: "completed", // new | completed | ...
                    input_instance_id: 0,
                    input_component_section: 0,
                    output_component: "mod_safran",
                    number_of_results: 3,
                  };
                  break;
                case "rec.simpler-safran-then-already-completed":
                  req = {
                    input_component: "mod_assign",
                    input_condition: "completed", // new | completed | ...
                    input_instance_id: 0,
                    input_component_section: 0,
                    output_component: "mod_safran",
                    number_of_results: 3,
                  };
                  break;
                case "rec.quiz-like-longpage":
                  req = {
                    input_component: "mod_assign",
                    input_condition: "completed", // new | completed | ...
                    input_instance_id: 0,
                    input_component_section: 0,
                    output_component: "mod_safran",
                    number_of_results: 3,
                  };
                  break;
              }
              request_array[String(text.match(re))] = req;
            }
          }
          // compute links for the rec-tags
          Communication.webservice("get_content_recommendations", {
            data: {
              course_id: RuleManager.course_id,
              requests: request_array,
              /*input_type: "mod_assign",
                            input_type_id: 0,
                            input_type_section: 0,
                            output_type: "mod_safran",
                            number_of_results: 3,*/
            },
          })
            .then((response) => {
              console.log("RESPONSE", response);
            })
            .catch((error) => {
              console.error("Error@rule_manager/set_rule_execution: ", error);
            });

          break;

        case EActionAugmentation.NEXT_STEP:
          // Include next learning steps, e.g. by using q-matrix
          break;
        case EActionAugmentation.LLM_PROMPT:
          //Define a Prompt for an LLM.
          break;
        //case 3: Sugest activity type in section: Your reading activity is high, but assessment attempts are low. We suggest to do more assessments {link_to_safran}
      }
    }
    return text;
  }

  private resetStoredPrompts(): void {
    let _this = this;
    let openRequest = indexedDB.open("ari_prompts", 3); // Increment version to trigger upgrade

    openRequest.onupgradeneeded = function () {
      let db = openRequest.result;
      if (!db.objectStoreNames.contains("prompts")) {
        db.createObjectStore("prompts", { keyPath: "id" });
      }
    };

    openRequest.onsuccess = function () {
      let db = openRequest.result;

      db.onversionchange = function () {
        db.close();
        console.error(
          "IndexedDB is outdated, please reload the page. See RuleManager /resetStoredPrompts/"
        );
      };

      let transaction = db.transaction("prompts", "readwrite");
      let promptsStore = transaction.objectStore("prompts");
      let result = promptsStore.getAll();

      result.onsuccess = function (success) {
        // Fix: Add type assertion and null check
        let allKeys: IStoredPromptConfig[] =
          (success.target as IDBRequest)?.result || [];
        console.log("before-loop");

        for (let i = 0; i < allKeys.length; i++) {
          console.log("ARI::Reseted rule in indexeddb: ", allKeys[i].id);
          _this.updatePromptAtDB(db, allKeys[i], "valid", false);
        }
      };
    };

    openRequest.onerror = function () {
      console.error("IndexedDB error:", openRequest.error);
    };
  }

  // @ts-ignore
  private updatePromptAtDB(db, dbkey, key: string, value: any): void {
    let _this = this;
    const objectStore = db
      .transaction("prompts", "readwrite")
      .objectStore("prompts");
    const objectStoreRequest = objectStore.get(dbkey.id);
    objectStoreRequest.onsuccess = () => {
      const item = objectStoreRequest.result;
      item[key] = value;
      const updateRequest = objectStore.put(item);
      updateRequest.onsuccess = () => {
        //console.log(`ARIX 4 updated: ${updateRequest.result}`);
        _this.getPromptFromDB(db, updateRequest.result);
      };
      updateRequest.onerror = (e) => {
        console.error(
          `ARI:: indexdeb read/update error @ updatePromptAtDB: ${e}`
        );
      };
    };
  }

  // @ts-ignore
  private getPromptFromDB(db, dbkey): void {
    const objectStore = db
      .transaction("prompts", "readonly")
      .objectStore("prompts");
    const objectStoreRequest = objectStore.get(dbkey);
    objectStoreRequest.onsuccess = () => {
      console.log(
        "ARI::got prompt from store: ",
        dbkey,
        objectStoreRequest.result
      );
    };
    objectStoreRequest.onerror = (e) => {
      console.error(`ARI:: indexdeb read error @ getPromptFromDB: ${e}`);
    };
  }

  /**
   *
   * @param arr Returns the keys of the first two nested levels of the Learner Model
   * @returns
   */
  public static getNestedKeys(arr: Object, prefix: string = ""): string[] {
    let res: Array<string> = [];
    Object.keys(arr).forEach((item) => {
      if (typeof arr[item] != "object") {
        res.push(prefix + "." + item);
      }
      if (typeof arr[item] == "object" && Object.keys(arr[item]) != null) {
        Object.keys(arr[item]).forEach((iitem) => {
          if (typeof arr[item][iitem] != "object") {
            res.push(prefix + "." + item + "." + iitem);
          }
          // TODO iterate on the third level
        });
      }
    });
    return res;
  }

  /**
           * duration?: number;
              opened?:number;
              closed?: number;
              viewportAccessed?: number;
              hovered?: number;
              agreed?: number;
              dismissed?: number;
              dived?: number;
           * @param id 
           * @param params 
           */
  public storeActorStats(id: string, params: IRuleActorStats) {
    // @ts-ignore
    let instance = this.activeActors[id];
    if (instance === null) {
      instance = {
        opened: 0,
        closed: 0,
        viewportAccessed: 0,
        hovered: 0,
        agreed: 0,
        dismissed: 0,
        dived: 0,
      };
    }

    instance.duration =
      params.duration === undefined ? undefined : params.duration;
  }

  /**
   * Triggers a promp for local storage
   * @param title
   * @param message Message body
   */
  public static initiateActorStoredPrompt(
    action_id: number,
    section: string,
    type: EActionType,
    category: EActionCategory,
    title: string,
    message: string,
    indicator?: string
  ): boolean {
    let config = <IStoredPromptConfig>{
      id: "storedprompt-" + this.lm.user.user_id + "-" + action_id, //uniqid(),
      section: section,
      type: type,
      category: category,
      indicatorhook: indicator !== undefined ? indicator : "nix",
      title: title,
      valid: true,
      message: message,
      timecreated: Date.now(),
    };
    new StoredPrompt(config);
    return true;
  }

  /**
   * Triggers a HTML prompt
   * @param title Modal title
   * @param message Message body
   */
  public static initiateActorHtmlPrompt(
    hook: string,
    message: string,
    indicatorhook?: string
  ): boolean {
    let config = <IHtmlPromptConfig>{
      id: "htmlprompt-" + uniqid(),
      hook: hook,
      indicatorhook: indicatorhook !== undefined ? indicatorhook : undefined,
      content: {
        message: message,
        /*urgency?:EHtmlPromptUrgency;
                                        html?:string;
                                        style?:string;*/
      },
    };
    let action = new HtmlPrompt(config);
    return action.run();
  }

  /**
   * Triggers a alert window as actor
   * @param title Modal title
   * @param message Message body
   */
  public static initiateActorAlert(message: string): void {
    //let start: number = 0, end: number = 0;
    if (message.length > 0) {
      //start = new Date().getDate();
      Alert(message);
      //end = new Date().getDate();
    }
    //this.storeActorStats("bam", { duration: (end - start) });
  }

  /**
   * Triggers a css style change as a actor
   * @param selector DOM selctor to be styled
   * @param message Message body
   */
  public static initiateActorStyle(selector: string): void {
    //let start: number = 0, end: number = 0;
    //start = new Date().getDate();
    StyleHandler.style({
      documentReady: true,
      selector: selector,
      property: "color",
      value: "red",
    });
    StyleHandler.animate({
      documentReady: true,
      selector: selector,
      params: {
        width: "70%",
        opacity: 0.4,
        marginLeft: "0.6in",
        fontSize: "3em",
        borderWidth: "10px",
      },
      duration: 1500,
    });
    //end = new Date().getDate();

    //this.storeActorStats("bam", { duration: (end - start) });
  }

  /**
   * Triggers a modal Window
   * @param title Modal title
   * @param message Message body
   */
  public static initiateActorModal(title: string, message: string): void {
    let config = <IModalConfig>{
      id: "modal-" + uniqid(),
      content: {
        header:
          '<h5 class="modal-title" id="exampleModalLabel">' + title + "</h5>",
        body: "<p>" + message + "</p>",
        footer:
          '<button type="button" class="btn btn-secondary" data-dismiss="modal">Jetzt nicht</button> \
            <button type="button" class="btn btn-primary">OK, habe verstanden</button>',
      },
      options: {
        centerVertically: true,
        show: true,
        focus: true,
        keyboard: true,
        backdrop: true,
        animate: true,
        size: EModalSize.small,
        showCloseButton: true,
      },
    };
    new Modal(config);
  }
}

export interface IRuleActorStats {
  duration?: number;
  opened?: number;
  closed?: number;
  viewportAccessed?: number;
  hovered?: number;
  agreed?: number;
  dismissed?: number;
  dived?: number;
}
