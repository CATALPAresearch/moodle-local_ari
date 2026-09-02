<br>
<div align="center">

![](pix/promotion/longpage.gif)

</div>

<br>
<h1 align="center">ARI: Adaptation Rule Interface</h1>

_ARI_ (local_ari) is a Moodle local plugin that lets course teams define **adaptation rules**: conditions evaluated against a per-user, per-course learner model, paired with actions — prompts, messages, style changes, and more — that fire once those conditions are met. It adds lightweight, rule-based interventions and nudges to any Moodle course without changing the course content itself.

<p align="center" style="font-size:1.4em; font-weight:bold;">
  <a href="#key-features">Key Features</a> •
  <a href="#how-to-use">How To Use</a> •
  <a href="#download">Download</a> •
  <a href="#credits">Credits</a> •
  <a href="#related">Related</a> •
  <a href="#citation">Citation</a> •
  <a href="#license">License</a>
</p>
<br><br>

<!-- development-related badges -->

[![Maintenance](https://img.shields.io/badge/Maintained%3F-yes-green.svg)](https://github.com/CATALPAresearch/mod_longpage/commit-activity)
[![github latest commit](https://badgen.net/github/last-commit/CATALPAresearch/mod_longpage)](https://github.com/CATALPAresearch/mod_longpage/commit/)
[![github contributors](https://badgen.net/github/contributors/CATALPAresearch/mod_longpage)](https://github.com/CATALPAresearch/mod_longpage/contributors/)
[![github issues](https://img.shields.io/github/issues/CATALPAresearch/mod_longpage.svg)](https://github.com/CATALPAresearch/mod_longpage/issues/)
[![GPLv3 license](https://img.shields.io/badge/License-GPLv3-green.svg)](http://perso.crans.org/besson/LICENSE.html)

![https://img.shields.io/badge/any_text-you_like-blue](https://img.shields.io/badge/Tested_Moodle_versions-3.5_to_3.11-green)
![](https://img.shields.io/badge/PHP-7.4_to_8.0.29-green)
![](https://img.shields.io/badge/NPM-~10.2.3-green)
![](https://img.shields.io/badge/node.js-~18.17.0-green)
![](https://img.shields.io/badge/vue.js-2-green)

<!-- Maturity-related badges
see: https://github.com/mkenney/software-guides/blob/master/STABILITY-BADGES.md
-->

[![stability-mature](https://img.shields.io/badge/stability-mature-008000.svg)](https://github.com/mkenney/software-guides/blob/master/STABILITY-BADGES.md#experimental)
![](https://img.shields.io/badge/years_in_productive_use-1-darkgreen)
![](https://img.shields.io/badge/used_in_unique_courses-1-darkgreen)

<!-- AI-related and LA-related badges -->
<!--
https://nutrition-facts.ai/

Privacy Ladder Level
Feature is Optional
Model type
Base model
Base Model Trained with Customer Data
Customer Data is Shared with Model Vendor
Training Data Anonymized
Data Deletion
Human in the Loop
Data Retention
Compliance
-->

![](https://img.shields.io/badge/collects_clickstream_data-no-blue)
![](https://img.shields.io/badge/collects_scroll_data-no-blue)
![](https://img.shields.io/badge/collects_mouse_data-no-blue)
![](https://img.shields.io/badge/collects_audio_data-no-blue)
![](https://img.shields.io/badge/collects_video_data-no-blue)
![](https://img.shields.io/badge/data_shared_with_vendor-no-blue)

![](https://img.shields.io/badge/AI_methods-recommender_system-blue)
![](https://img.shields.io/badge/Base_model-none-blue)
![](https://img.shields.io/badge/Feature_is_optional-yes-blue)
![](https://img.shields.io/badge/Human_in_the_loop-yes-blue)

<br><br>

<p align="center" hidden>
  ![Screenshot of the GUI to read and annotate](./screenshot.png)
</p>

# Key Features

**Adaptation Rule Board**

- Create, edit, update, delete adaptation rules
- A rule consists of conditions using learner model keys, operators, and user-defined threshold values. If the rule conditions are fulfulled the actions are triggered. An action includes instructions and inputs for the individual selected actors.
- statistics how often a rule was triggered
- activate/deactive rule for every course

**Sensors**

- current Moodle page
- idle time
- Get data of the screen, the browser, the current used tab, the OS, the geolocation of mobile devices, the acceleration of mobile devices

**Actors**

- Send notifications or messages using the Moodle API
- Display popup, confirm or prompt messages over native JS
- Notify user with vibration
- Change CSS style of any DOM object
- Inject DOM elements

**Learner Model**

- Comprehensive set of over 200 features of individual users per course
- Including data of mod_page, mod_assign, mod_quiz, mod_longpage, mod_usenet, mod_safran
- Extensible for other activity plugins

**Data Interfaces**

- Within Moodle other plugins can consume rule actions through items stored in the indexedDB on client-side
- University API (Python):
  - load content model
  - grasp course enrollments and grades from university database

<!--
* Management of cookies
* Navigation through the history
* Create service worker e.g. to receive push messages or create offline pages/reader
* Create webworker to increase the performance
* Communicate with moodle over a standard communication class
-->

## Roadmap and Limitations

**Roadmap**

- Extend the controller to let the backend access the different classes over the communication
- handle the SQL seed better. Handle the modul_name_ids to collect the current id mappings for source and targets
- implement the content model in php
- refactor the webservices
- define a learner model task for storing user-related learner modes every day or week
- provide a demo

**Limitations**

- Rule conditions can currently only reference per-activity learner model data (e.g. `mod_quiz`, `mod_assign`); course-level aggregates (total time spent, session count, etc.) are not yet exposed as a condition source.
- Condition threshold values are whole numbers; ratio-based conditions (e.g. "average score below 50%") cannot be expressed yet.
- A few operators (`similar`, the `sum()`/`sumR()` family) and the "augmentations" system (e.g. injecting related-resource recommendations or LLM-generated text into an action) are only partially implemented.
- Keyword extraction for the Content Model runs offline in Python (spaCy's German NLP pipeline) and is imported into Moodle as a separate step — it is not computed live and does not consider semantics or cross-language similarity.
- The rule engine, actors, and sensors (TypeScript/Vue) do not yet have automated test coverage.

## How To Use

For installation you should use your terminal.

```bash
# 1. Clone the repository into the 'local' folder of your Moodle instance:
git clone https://github.com/CATALPAresearch/moodle-local_ari

# 2. Rename the plugin folder
mv local-ari ari

# 3. Enter the folder and install the dependencies:
cd vue
npm install

# 4. Build the coe
npm run build

# 5. Install the plugin using the terminal
# Alternatively, open the Moodle administration area in your web browser and follow the instructions
php admin/cli/uninstall_plugins.php --plugins=local_ari --run
php admin/cli/upgrade.php

# 6. To view the local plugin, call its directory in your web browser  (for example: http://localhost/moodle/local/ari/)
```

**Trouble shooting**

- run `export NODE_OPTIONS=--openssl-legacy-provider` in a terminal in the vue folder if the error "ERR_OSSL_EVP_UNSUPPORTED" appears
- purge all caches in Moodle

**Plugin Settings**

_ARI_ has no configurable settings page. Access is controlled entirely through Moodle capabilities:

- `moodle/analytics:managemodels` — site-wide access to the Adaptation Rule Board, Learner Model, and Content Model pages.
- `local/ari:managerules` — course-scoped rule authoring, granted by default to the Teacher (editing) and Manager roles.

## Getting into Development

```bash
# Use hot reloading during teh developmen of vue components
cd vue
npm run watch

# Upload the code to your test or production system
$ rsync -r ./* aple-test:/var/moodle/htdocs/moodle/local/ari/ --exclude={'.env','node_modules','*.git','.DS_Store','.gitignore','.vscode'}
```


## Credits

This software uses the following open source packages:
[vue.js](https://vuejs.org/),
[vuex](https://vuex.vuejs.org/),
[node.js](https://nodejs.org/).

## Related

none

## Citation

**Cite this software:**

tba.

**Research articles and datasets about Longpage:**

- Seidel, N. (2025). Architecture for Gradually AI-teamed Adaptation Rules in Learning Management Systems. Proceedings of the 17th International Conference on Computer Supported Education - Volume 1: CSEDU, 243–254. https://doi.org/10.5220/0013215800003932

## You may also like ...

- [format_serial3](https//github.com/catalparesearch/format_serial3) - Learning Analytics Dashboard for Moodle Courses
- [mod_longpage](https//github.com/catalparesearch/mod_longpage) - Support reading of long texts
- [mod_hypercast](https://github.com/nise/mod_hypercast) - Hyperaudio player for course texts supporting audio cues, text2speech conversion, text comments, and collaborative listining experiences

## License

[GNU GPL v3 or later](http://www.gnu.org/copyleft/gpl.html)

## Contributors

- Niels Seidel [@nise81](https://twitter.com/nise81)
- Marc Burchart

---

<a href="https://www.fernuni-hagen.de/english/research/clusters/catalpa/"><img src="pix/promotion/catalpa.jpg" width="300" /></a>
<a href="https://www.fernuni-hagen.de/"><img src="pix/promotion/fernuni.jpg" width="250" /></a>
