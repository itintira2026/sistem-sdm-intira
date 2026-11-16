import "./bootstrap";

import Alpine from "alpinejs";
import { initLiveSearch } from "./live-search";
import { resultEditor, resultIndicator } from "./kpi-settings";
import { systemGuide } from "./system-guide";
import { taskPeriod } from "./task-period";
import { initAttendanceUi } from "./attendance-ui";

window.Alpine = Alpine;
window.taskPeriod = taskPeriod;

Alpine.data('kpiResultEditor', resultEditor);
Alpine.data('kpiResultIndicator', resultIndicator);
Alpine.data('systemGuide', systemGuide);

Alpine.start();

initLiveSearch();
initAttendanceUi();
