/*!
 * Planninq v2 component registry (ADR-036).
 *
 * Kind-tagged map passed as the `registry` prop to CnAppRoot. CnPageRenderer
 * resolves every manifest-referenced component name — `type:"custom"` page
 * components and the dashboard's slot-mounted widget — against this map,
 * keying on the `kind` discriminator.
 *
 * Planninq's pages are hand-written Vue views rather than declarative index /
 * detail pages: the manifest owns the ROUTES, the NAVIGATION and the dashboard,
 * and each view is mounted by name from here. That is the Tier-1 shape from
 * docs/migrating-to-manifest.md, and it is what "manifest driven" means for an
 * app whose screens are boards and timelines rather than object tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

// NOTE: the dashboard's DashboardPanels component is NOT registered here. A
// dashboard widget TYPE resolves against the library's own widget catalog via
// registerDashboardWidget() in main.js; this registry is for page components
// and slot overrides only.
import { defineAsyncComponent } from 'vue'

/**
 * One registry component, loaded on first render (PERF-HANDOFF fleet lazy
 * registry, pipelinq#4543): keeps every page out of planninq-main.js, so a
 * page downloads only its own code.
 *
 * @param {() => Promise<object>} loader Dynamic import of the component's SFC.
 * @return {object} An async component.
 */
const lazy = (loader) => defineAsyncComponent(loader)

const TimetableScenarioCompare = lazy(() => import('./components/TimetableScenarioCompare.vue'))
const TimetableScenarioSections = lazy(() => import('./components/TimetableScenarioSections.vue'))
const TimetableWishDialog = lazy(() => import('./dialogs/TimetableWishDialog.vue'))
const Boards = lazy(() => import('./views/Boards.vue'))
const MyCalendar = lazy(() => import('./views/MyCalendar.vue'))
const MyReports = lazy(() => import('./views/MyReports.vue'))
const MyWork = lazy(() => import('./views/MyWork.vue'))
const Portfolio = lazy(() => import('./views/Portfolio.vue'))
const PortfolioFinance = lazy(() => import('./views/PortfolioFinance.vue'))
const PortfolioFlow = lazy(() => import('./views/PortfolioFlow.vue'))
const PortfolioStatus = lazy(() => import('./views/PortfolioStatus.vue'))
const PortfolioTimeline = lazy(() => import('./views/PortfolioTimeline.vue'))
const ProjectBacklog = lazy(() => import('./views/ProjectBacklog.vue'))
const ProjectBoard = lazy(() => import('./views/ProjectBoard.vue'))
const ProjectCalendar = lazy(() => import('./views/ProjectCalendar.vue'))
const ProjectFinance = lazy(() => import('./views/ProjectFinance.vue'))
const ProjectFlow = lazy(() => import('./views/ProjectFlow.vue'))
const ProjectList = lazy(() => import('./views/ProjectList.vue'))
const ProjectLog = lazy(() => import('./views/ProjectLog.vue'))
const ProjectOverview = lazy(() => import('./views/ProjectOverview.vue'))
const ProjectPhases = lazy(() => import('./views/ProjectPhases.vue'))
const ProjectRisks = lazy(() => import('./views/ProjectRisks.vue'))
const ProjectStatus = lazy(() => import('./views/ProjectStatus.vue'))
const ProjectsView = lazy(() => import('./views/ProjectsView.vue'))
const ProjectTimeline = lazy(() => import('./views/ProjectTimeline.vue'))
const ProjectWiki = lazy(() => import('./views/ProjectWiki.vue'))
const ReportOwnerActions = lazy(() => import('./components/ReportOwnerActions.vue'))
const TaskDetail = lazy(() => import('./views/TaskDetail.vue'))
const Timesheet = lazy(() => import('./views/Timesheet.vue'))

/**
 * A routed page component — the target of a manifest `type:"custom"` page.
 *
 * @param {object} component The Vue component.
 * @return {object} Kind-tagged registry entry.
 */
function page(component) {
	return { kind: 'page', component }
}

/**
 * A component a manifest page mounts in one of its slots (page.slots).
 *
 * CnPageRenderer resolves a slot by registry name whatever its kind, but
 * CnAppRoot's mount-time validator throws on a kind it does not know, which
 * stops the rest of its mount. `section` is a known slot-component kind with
 * no required metadata.
 *
 * @param {object} component The Vue component.
 * @return {object} Kind-tagged registry entry.
 */
function slot(component) {
	return { kind: 'section', component }
}

export default {
	Boards: page(Boards),
	MyCalendar: page(MyCalendar),
	MyWork: page(MyWork),
	Portfolio: page(Portfolio),
	PortfolioFinance: page(PortfolioFinance),
	PortfolioStatus: page(PortfolioStatus),
	MyReports: page(MyReports),
	PortfolioFlow: page(PortfolioFlow),
	PortfolioTimeline: page(PortfolioTimeline),
	ProjectBacklog: page(ProjectBacklog),
	ProjectBoard: page(ProjectBoard),
	ProjectCalendar: page(ProjectCalendar),
	ProjectsView: page(ProjectsView),
	ProjectFinance: page(ProjectFinance),
	ProjectList: page(ProjectList),
	ProjectLog: page(ProjectLog),
	ProjectWiki: page(ProjectWiki),
	ProjectOverview: page(ProjectOverview),
	ProjectRisks: page(ProjectRisks),
	ProjectPhases: page(ProjectPhases),
	ProjectStatus: page(ProjectStatus),
	ProjectFlow: page(ProjectFlow),
	ProjectTimeline: page(ProjectTimeline),
	TaskDetail: page(TaskDetail),
	Timesheet: page(Timesheet),
	TimetableScenarioCompare: slot(TimetableScenarioCompare),
	ReportOwnerActions: slot(ReportOwnerActions),
	TimetableScenarioSections: slot(TimetableScenarioSections),
	TimetableWishDialog: slot(TimetableWishDialog),
}
