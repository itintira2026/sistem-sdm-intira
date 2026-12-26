import "./bootstrap";

import Alpine from "alpinejs";
import { initLiveSearch } from "./live-search";
import { resultEditor, resultIndicator } from "./kpi-settings";
import { systemGuide } from "./system-guide";
import { taskPeriod } from "./task-period";
import { taskWeightPlan } from "./task-weight-plan";
import { taskNumberCorrection } from "./task-number-correction";
import { taskTargets } from "./task-targets";
import { initAttendanceUi } from "./attendance-ui";

window.Alpine = Alpine;
window.taskPeriod = taskPeriod;
window.taskWeightPlan = taskWeightPlan;
window.taskTargets = taskTargets;

Alpine.data('kpiResultEditor', resultEditor);
Alpine.data('kpiResultIndicator', resultIndicator);
Alpine.data('systemGuide', systemGuide);
Alpine.data('taskNumberCorrection', taskNumberCorrection);

Alpine.start();

initLiveSearch();
initAttendanceUi();
