<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\SchoolSelectionController;
use App\Http\Controllers\MyProfileController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubjectAssignmentController;
use App\Http\Controllers\LessonGroupController;
use App\Http\Controllers\StaffTeachingController;
use App\Http\Controllers\SchoolDataQualityController;
use App\Http\Controllers\MyTeachingController;
use App\Http\Controllers\TeachingDelegationController;
use App\Http\Controllers\TeachingPreviewSelectorController;
use App\Http\Controllers\EducationCatalogController;
use App\Http\Controllers\LearningGoalController;
use App\Http\Controllers\Dko3EducationImportController;
use App\Http\Controllers\Dko3SubjectWizardController;
use App\Http\Controllers\EducationProgramController;
use App\Http\Controllers\Platform\PermissionMatrixController;
use App\Http\Controllers\Platform\SchoolController;
use App\Http\Controllers\Platform\SchoolLocationController;
use App\Http\Controllers\Platform\SchoolSettingsController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Platform\AccessAuditController;
use App\Http\Controllers\Platform\LoginAuditController;
use App\Http\Controllers\Platform\UserController;
use App\Http\Controllers\Platform\Dko3TeacherImportController;
use App\Http\Controllers\Platform\UserBulkController;
use App\Http\Controllers\Platform\SchoolRoleController;
use App\Http\Controllers\Platform\SchoolMemberController;
use App\Http\Controllers\School\MemberController;
use App\Http\Controllers\School\DashboardController;
use App\Http\Controllers\School\SettingsController as SchoolScopedSettingsController;
use App\Http\Controllers\School\LocationController as SchoolScopedLocationController;
use App\Http\Controllers\School\RoleController as SchoolRoleManagementController;


// Startpagina
Route::get('/', function () {
    return redirect()->route('login');
});

// Loginpagina en aanmelden
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.submit');

    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'requestLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');

    Route::get('/s/{slug}/login', [
        LoginController::class,
        'showSchoolLogin'
    ])->name('school.login');
});

// Dashboard: alleen toegankelijk na aanmelden
Route::middleware(['auth', 'auth.session'])->group(function () {
    // Iedere ingelogde gebruiker kan zijn eigen profiel wijzigen,
    // ongeacht schoolrol. Nooit platform- of schoolrechten via dit formulier.
    Route::get('/mijn-profiel', [MyProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/mijn-profiel', [MyProfileController::class, 'update'])->name('profile.update');
    Route::put('/mijn-profiel/wachtwoord', [MyProfileController::class, 'password'])
        ->middleware('throttle:5,1')->name('profile.password');

    Route::get('/dashboard', DashboardController::class)
    ->middleware('active.school')
    ->name('dashboard');

    // Beheer van schoolgebruikers vereist schoollidmaatschap en rechten.
    Route::middleware('active.school')->group(function () {
        // Eigen schoolbeheer, altijd afgeschermd door active.school én school.settings.
        Route::get('/school/instellingen', [SchoolScopedSettingsController::class, 'edit'])->name('school.settings.edit');
        Route::put('/school/instellingen', [SchoolScopedSettingsController::class, 'update'])->name('school.settings.update');
        Route::get('/school/vestigingen', [SchoolScopedLocationController::class, 'index'])->name('school.locations.index');
        Route::get('/school/vestigingen/nieuw', [SchoolScopedLocationController::class, 'create'])->name('school.locations.create');
        Route::post('/school/vestigingen', [SchoolScopedLocationController::class, 'store'])->name('school.locations.store');
        Route::get('/school/vestigingen/{location}/bewerken', [SchoolScopedLocationController::class, 'edit'])->name('school.locations.edit');
        Route::put('/school/vestigingen/{location}', [SchoolScopedLocationController::class, 'update'])->name('school.locations.update');

        Route::get('/school/rollen', [SchoolRoleManagementController::class, 'index'])->name('school.roles.index');
        Route::get('/school/rollen/create', [SchoolRoleManagementController::class, 'create'])->name('school.roles.create');
        Route::post('/school/rollen', [SchoolRoleManagementController::class, 'store'])->name('school.roles.store');
        Route::get('/school/rollen/{role}/edit', [SchoolRoleManagementController::class, 'edit'])->name('school.roles.edit');
        Route::put('/school/rollen/{role}', [SchoolRoleManagementController::class, 'update'])->name('school.roles.update');
        Route::delete('/school/rollen/{role}', [SchoolRoleManagementController::class, 'destroy'])->name('school.roles.destroy');

        // DKO-onderwijsaanbod: domeinen en vakken binnen de actieve school.
        Route::get('/school/onderwijsaanbod/leerdoelen', [LearningGoalController::class, 'index'])->name('school.education.goals');
        Route::get('/school/onderwijsaanbod/leerdoelen/leerplannen', [\App\Http\Controllers\CurriculumController::class, 'index'])->name('school.education.goals.curriculum');
        Route::post('/school/onderwijsaanbod/leerdoelen/gekoppeld', [\App\Http\Controllers\CurriculumController::class, 'saveInline'])->name('school.education.goals.curriculum.inline');
        Route::post('/school/onderwijsaanbod/leerdoelen/leerplannen', [\App\Http\Controllers\CurriculumController::class, 'storeVersion'])->name('school.education.goals.curriculum.store');
        Route::post('/school/onderwijsaanbod/leerdoelen/leerplannen/{version}/trajecten', [\App\Http\Controllers\CurriculumController::class, 'storeTrack'])->whereNumber('version')->name('school.education.goals.curriculum.tracks');
        Route::post('/school/onderwijsaanbod/leerdoelen/leerplannen/{version}/trajecten/{track}/plakken', [\App\Http\Controllers\CurriculumController::class, 'paste'])->whereNumber(['version','track'])->name('school.education.goals.curriculum.paste');
        Route::post('/school/onderwijsaanbod/leerdoelen/leerplannen/{version}/publiceren', [\App\Http\Controllers\CurriculumController::class, 'publish'])->whereNumber('version')->name('school.education.goals.curriculum.publish');
        Route::post('/school/onderwijsaanbod/leerdoelen/leerplannen/{version}/schooljaar', [\App\Http\Controllers\CurriculumController::class, 'assignYear'])->whereNumber('version')->name('school.education.goals.curriculum.year');
        Route::post('/school/onderwijsaanbod/kerncompetenties', [LearningGoalController::class, 'storeCompetency'])->name('school.education.competencies.store');
        Route::put('/school/onderwijsaanbod/kerncompetenties/{competency}', [LearningGoalController::class, 'updateCompetency'])->name('school.education.competencies.update');
        Route::post('/school/onderwijsaanbod/leerdoelen', [LearningGoalController::class, 'storeGoal'])->name('school.education.goals.store');
        Route::put('/school/onderwijsaanbod/leerdoelen/{goal}', [LearningGoalController::class, 'updateGoal'])->name('school.education.goals.update');
        Route::post('/school/onderwijsaanbod/leerdoelen/import', [LearningGoalController::class, 'import'])->name('school.education.goals.import');
        Route::post('/school/onderwijsaanbod/leerdoelen/reset-oude-doelen', [LearningGoalController::class, 'resetLegacy'])->name('school.education.goals.reset-legacy');
        Route::get('/school/onderwijsaanbod', [EducationCatalogController::class, 'index'])->name('school.education.index');
        Route::post('/school/onderwijsaanbod/domeinen', [EducationCatalogController::class, 'storeDomain'])->name('school.education.domains.store');
        Route::put('/school/onderwijsaanbod/domeinen/{domain}', [EducationCatalogController::class, 'updateDomain'])->name('school.education.domains.update');
        Route::delete('/school/onderwijsaanbod/domeinen/{domain}', [EducationCatalogController::class, 'destroyDomain'])->name('school.education.domains.destroy');
        Route::post('/school/onderwijsaanbod/vakken', [EducationCatalogController::class, 'storeSubject'])->name('school.education.subjects.store');
        Route::put('/school/onderwijsaanbod/vakken/{subject}', [EducationCatalogController::class, 'updateSubject'])->name('school.education.subjects.update');
        Route::delete('/school/onderwijsaanbod/vakken/{subject}', [EducationCatalogController::class, 'destroySubject'])->name('school.education.subjects.destroy');

        Route::post('/school/onderwijsaanbod/graden', [EducationProgramController::class, 'saveDomainGrade'])->name('school.education.grades.save');
        Route::get('/school/onderwijsaanbod/opleidingen', [EducationProgramController::class, 'index'])->name('school.education.programs');
        Route::post('/school/onderwijsaanbod/opleidingen', [EducationProgramController::class, 'storeProgram'])->name('school.education.programs.store');
        Route::put('/school/onderwijsaanbod/opleidingen/{program}', [EducationProgramController::class, 'updateProgram'])->name('school.education.programs.update');
        Route::post('/school/onderwijsaanbod/opties', [EducationProgramController::class, 'storeOption'])->name('school.education.options.store');
        Route::put('/school/onderwijsaanbod/opties/{option}', [EducationProgramController::class, 'updateOption'])->name('school.education.options.update');
        Route::post('/school/onderwijsaanbod/vakprogramma', [EducationProgramController::class, 'storeOffering'])->name('school.education.offerings.store');
        Route::put('/school/onderwijsaanbod/vakprogramma/{offering}', [EducationProgramController::class, 'updateOffering'])->name('school.education.offerings.update');
        Route::post('/school/onderwijsaanbod/leerjaren', [EducationProgramController::class, 'storeGradeYear'])->name('school.education.years.store');
        Route::post('/school/onderwijsaanbod/leerjaren-per-vak', [EducationProgramController::class, 'saveSubjectYearMatrix'])->name('school.education.subject-years.matrix');
        Route::put('/school/onderwijsaanbod/leerjaren-per-vak/{subject}', [EducationProgramController::class, 'saveSubjectYears'])->name('school.education.subject-years.save');
        Route::put('/school/onderwijsaanbod/leerjaren/{gradeYear}', [EducationProgramController::class, 'updateGradeYear'])->name('school.education.years.update');

        Route::get('/school/onderwijsaanbod/import', [Dko3EducationImportController::class, 'form'])->name('school.education.imports');
        Route::get('/school/onderwijsaanbod/vakkenwizard', [Dko3SubjectWizardController::class, 'index'])->name('school.education.wizard.index');
        Route::post('/school/onderwijsaanbod/vakkenwizard', [Dko3SubjectWizardController::class, 'start'])->middleware('throttle:10,1')->name('school.education.wizard.start');
        Route::get('/school/onderwijsaanbod/vakkenwizard/{draft}', [Dko3SubjectWizardController::class, 'show'])->whereNumber('draft')->name('school.education.wizard.show');
        Route::post('/school/onderwijsaanbod/vakkenwizard/{draft}/save', [Dko3SubjectWizardController::class, 'save'])->whereNumber('draft')->name('school.education.wizard.save');
        Route::post('/school/onderwijsaanbod/vakkenwizard/{draft}/restart', [Dko3SubjectWizardController::class, 'restart'])->whereNumber('draft')->name('school.education.wizard.restart');
        Route::post('/school/onderwijsaanbod/vakkenwizard/{draft}/reset-choice', [Dko3SubjectWizardController::class, 'resetChoice'])->whereNumber('draft')->name('school.education.wizard.resetChoice');
        Route::post('/school/onderwijsaanbod/vakkenwizard/{draft}/master', [Dko3SubjectWizardController::class, 'createMaster'])->whereNumber('draft')->name('school.education.wizard.createMaster');
        Route::post('/school/onderwijsaanbod/vakkenwizard/{draft}/commit', [Dko3SubjectWizardController::class, 'commit'])->whereNumber('draft')->name('school.education.wizard.commit');
        Route::post('/school/onderwijsaanbod/vakkenwizard/{draft}/cancel', [Dko3SubjectWizardController::class, 'cancel'])->whereNumber('draft')->name('school.education.wizard.cancel');
        Route::post('/school/onderwijsaanbod/import/voorbeeld', [Dko3EducationImportController::class, 'preview'])->name('school.education.imports.preview');
        Route::post('/school/onderwijsaanbod/import/bevestig', [Dko3EducationImportController::class, 'commit'])->name('school.education.imports.commit');
        Route::post('/school/onderwijsaanbod/import/herstel', [Dko3EducationImportController::class, 'restoreDeleted'])->middleware('throttle:10,1')->name('school.education.imports.restore');

        // Leerlingen: alleen toegang binnen de actieve school met passende rechten.
        Route::post('/school/leerlingen/bulk', [StudentController::class, 'bulk'])->middleware('throttle:10,1')->name('school.students.bulk');
        Route::get('/school/leerlingen', [StudentController::class, 'index'])->name('school.students.index');
        Route::get('/school/vaktoewijzingen', [SubjectAssignmentController::class, 'index'])->name('school.assignments.index');
        Route::get('/school/lesopdrachten', [StaffTeachingController::class, 'index'])->name('school.staff-teaching.index');
        Route::get('/school/vervangingen', [TeachingDelegationController::class, 'index'])->name('school.delegations.index');
        Route::get('/school/vervangingen/nieuw', [TeachingDelegationController::class, 'create'])->name('school.delegations.create');
        Route::post('/school/vervangingen', [TeachingDelegationController::class, 'store'])->name('school.delegations.store');
        Route::post('/school/vervangingen/{delegation}/beeindigen', [TeachingDelegationController::class, 'revoke'])->whereNumber('delegation')->name('school.delegations.revoke');
        Route::get('/school/gegevenscontrole', SchoolDataQualityController::class)->name('school.data-quality.index');
        Route::get('/school/gegevenscontrole/lesgroepen-herstellen', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'repair'])->name('school.data-quality.repair');
        Route::post('/school/gegevenscontrole/lesgroepen-herstellen', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'apply'])->middleware('throttle:10,1,dko3-repair')->name('school.data-quality.repair.apply');
        Route::get('/school/gegevenscontrole/lesgegevens-resetten', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'reset'])->name('school.data-quality.reset');
        Route::post('/school/gegevenscontrole/lesgegevens-resetten', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'executeReset'])->middleware('throttle:3,1,dko3-reset')->name('school.data-quality.reset.execute');
        Route::get('/school/inloggen-als', TeachingPreviewSelectorController::class)->name('school.teaching.choose');
        Route::get('/school/personeel/{user}/lesopdracht', [StaffTeachingController::class, 'show'])->whereNumber('user')->name('school.staff-teaching.show');
        Route::get('/school/personeel/{user}/bekijken-als', [MyTeachingController::class, 'preview'])->whereNumber('user')->name('school.teaching.preview');
        Route::get('/school/mijn-onderwijs', [MyTeachingController::class, 'index'])->name('school.my-teaching.index');
        Route::get('/school/lesgroepen', [LessonGroupController::class, 'index'])->name('school.lesson-groups.index');
        Route::get('/school/lesgroepen/nieuw', [LessonGroupController::class, 'create'])->name('school.lesson-groups.create');
        Route::post('/school/lesgroepen', [LessonGroupController::class, 'store'])->name('school.lesson-groups.store');
        Route::get('/school/lesgroepen/{group}', [LessonGroupController::class, 'show'])->whereNumber('group')->name('school.lesson-groups.show');
        Route::put('/school/lesgroepen/{group}', [LessonGroupController::class, 'update'])->whereNumber('group')->name('school.lesson-groups.update');
        Route::post('/school/lesgroepen/{group}/leerlingen', [LessonGroupController::class, 'roster'])->whereNumber('group')->name('school.lesson-groups.roster');
        Route::get('/school/lesgroepen/{group}/leerling-toevoegen', [LessonGroupController::class, 'addStudent'])->whereNumber('group')->name('school.lesson-groups.students.add');
        Route::post('/school/lesgroepen/{group}/leerling-toevoegen', [LessonGroupController::class, 'storeStudent'])->whereNumber('group')->name('school.lesson-groups.students.store');
        Route::post('/school/lesgroepen/{group}/archiveren', [LessonGroupController::class, 'archive'])->whereNumber('group')->name('school.lesson-groups.archive');
        Route::get('/school/vaktoewijzingen/export', [SubjectAssignmentController::class, 'export'])->middleware('throttle:10,1')->name('school.assignments.export');
        Route::get('/school/vaktoewijzingen/nieuw', [SubjectAssignmentController::class, 'form'])->name('school.assignments.create');
        Route::post('/school/vaktoewijzingen', [SubjectAssignmentController::class, 'store'])->name('school.assignments.store');
        Route::post('/school/vaktoewijzingen/bulk', [SubjectAssignmentController::class, 'bulk'])->name('school.assignments.bulk');
        Route::get('/school/vaktoewijzingen/{assignment}', [SubjectAssignmentController::class, 'form'])->whereNumber('assignment')->name('school.assignments.edit');
        Route::put('/school/vaktoewijzingen/{assignment}', [SubjectAssignmentController::class, 'update'])->whereNumber('assignment')->name('school.assignments.update');
        Route::get('/school/leerlingen/nieuw', [StudentController::class, 'create'])->name('school.students.create');
        Route::post('/school/leerlingen', [StudentController::class, 'store'])->name('school.students.store');
        Route::get('/school/leerlingen/import', [StudentController::class, 'importForm'])->name('school.students.import');
        Route::post('/school/leerlingen/import/voorbeeld', [StudentController::class, 'preview'])->name('school.students.preview');
        Route::post('/school/leerlingen/import/bevestig', [StudentController::class, 'commit'])->name('school.students.commit');
        Route::post('/school/leerlingen/{student}/vakken', [StudentController::class, 'storeSubjectEnrollment'])->name('school.students.subjects.store');
        Route::put('/school/leerlingen/vakken/{enrollment}', [StudentController::class, 'updateSubjectEnrollment'])->name('school.students.subjects.update');
        Route::delete('/school/leerlingen/vakken/{enrollment}', [StudentController::class, 'destroySubjectEnrollment'])->name('school.students.subjects.destroy');
        Route::post('/school/leerlingen/{student}/trajecten', [StudentController::class, 'storeProgramEnrollment'])->name('school.students.programs.store');
        Route::put('/school/leerlingen/trajecten/{enrollment}', [StudentController::class, 'updateProgramEnrollment'])->name('school.students.programs.update');
        Route::get('/school/leerlingen/{student}', [StudentController::class, 'show'])->whereNumber('student')->name('school.students.show');
        Route::get('/school/leerlingen/{student}/bewerken', [StudentController::class, 'edit'])->name('school.students.edit');
        Route::put('/school/leerlingen/{student}', [StudentController::class, 'update'])->name('school.students.update');

        Route::post('/school/gebruikers/bulk', [MemberController::class, 'bulk'])
            ->middleware('throttle:5,1')->name('school.members.bulk');
        Route::get('/school/gebruikers', [MemberController::class, 'index'])
            ->name('school.members.index');
        Route::post('/school/gebruikers', [MemberController::class, 'store'])
            ->name('school.members.store');
        Route::post('/school/gebruikers/{user}/wachtwoordlink', [MemberController::class, 'sendSetupLink'])
            ->middleware('throttle:3,1')
            ->name('school.members.setup-link');
        Route::get('/school/gebruikers/{user}/bewerken', [MemberController::class, 'edit'])
            ->name('school.members.edit');
        Route::post('/school/gebruikers/{user}/archiveren',[\App\Http\Controllers\StaffArchiveController::class,'archive'])->name('school.members.archive');
        Route::post('/school/gebruikers/{user}/herstellen',[\App\Http\Controllers\StaffArchiveController::class,'restore'])->name('school.members.restore');
        Route::put('/school/gebruikers/{user}/gegevens', [MemberController::class, 'updateDetails'])
            ->name('school.members.details.update');
        Route::put('/school/gebruikers/{user}', [MemberController::class, 'update'])
            ->name('school.members.update');
    });

    Route::post('/logout', [LoginController::class, 'logout'])
        ->name('logout');

    Route::get('/schools/select', [
        SchoolSelectionController::class,
        'index'
    ])->name('schools.select');

    Route::post('/schools/select', [
        SchoolSelectionController::class,
        'select'
    ])->name('schools.select.store');

});


// Centraal platformbeheer
Route::middleware(['auth', 'auth.session', 'platform.admin'])
    ->prefix('platform')
    ->name('platform.')
    ->group(function () {

        Route::get('/', \App\Http\Controllers\Platform\DashboardController::class)->name('dashboard');


        Route::get('/systeemprestaties', [\App\Http\Controllers\Platform\OperationsController::class, 'performance'])->name('operations.performance');
        Route::post('/systeemprestaties/nieuwe-meting', [\App\Http\Controllers\Platform\OperationsController::class, 'startBaseline'])->name('operations.baseline');
        Route::get('/beveiliging', [\App\Http\Controllers\Platform\OperationsController::class, 'security'])->name('operations.security');
        Route::get('/geplande-taken', [\App\Http\Controllers\Platform\OperationsController::class, 'tasks'])->name('operations.tasks');
        Route::get('/backups', [\App\Http\Controllers\Platform\OperationsController::class, 'backups'])->name('operations.backups');

        // Platformbeheer: hetzelfde schoolgebonden onderwijsaanbod met academiekeuze.
        Route::get('/onderwijsaanbod/leerdoelen', [LearningGoalController::class, 'index'])->name('education.goals');
        Route::get('/onderwijsaanbod/leerdoelen/leerplannen', [\App\Http\Controllers\CurriculumController::class, 'index'])->name('education.goals.curriculum');
        Route::post('/onderwijsaanbod/leerdoelen/gekoppeld', [\App\Http\Controllers\CurriculumController::class, 'saveInline'])->name('education.goals.curriculum.inline');
        Route::post('/onderwijsaanbod/leerdoelen/leerplannen', [\App\Http\Controllers\CurriculumController::class, 'storeVersion'])->name('education.goals.curriculum.store');
        Route::post('/onderwijsaanbod/leerdoelen/leerplannen/{version}/trajecten', [\App\Http\Controllers\CurriculumController::class, 'storeTrack'])->whereNumber('version')->name('education.goals.curriculum.tracks');
        Route::post('/onderwijsaanbod/leerdoelen/leerplannen/{version}/trajecten/{track}/plakken', [\App\Http\Controllers\CurriculumController::class, 'paste'])->whereNumber(['version','track'])->name('education.goals.curriculum.paste');
        Route::post('/onderwijsaanbod/leerdoelen/leerplannen/{version}/publiceren', [\App\Http\Controllers\CurriculumController::class, 'publish'])->whereNumber('version')->name('education.goals.curriculum.publish');
        Route::post('/onderwijsaanbod/leerdoelen/leerplannen/{version}/schooljaar', [\App\Http\Controllers\CurriculumController::class, 'assignYear'])->whereNumber('version')->name('education.goals.curriculum.year');
        Route::post('/onderwijsaanbod/kerncompetenties', [LearningGoalController::class, 'storeCompetency'])->name('education.competencies.store');
        Route::put('/onderwijsaanbod/kerncompetenties/{competency}', [LearningGoalController::class, 'updateCompetency'])->name('education.competencies.update');
        Route::post('/onderwijsaanbod/leerdoelen', [LearningGoalController::class, 'storeGoal'])->name('education.goals.store');
        Route::put('/onderwijsaanbod/leerdoelen/{goal}', [LearningGoalController::class, 'updateGoal'])->name('education.goals.update');
        Route::post('/onderwijsaanbod/leerdoelen/import', [LearningGoalController::class, 'import'])->name('education.goals.import');
        Route::post('/onderwijsaanbod/leerdoelen/reset-oude-doelen', [LearningGoalController::class, 'resetLegacy'])->name('education.goals.reset-legacy');
        Route::get('/onderwijsaanbod', [EducationCatalogController::class, 'index'])->name('education.index');
        Route::post('/onderwijsaanbod/domeinen', [EducationCatalogController::class, 'storeDomain'])->name('education.domains.store');
        Route::put('/onderwijsaanbod/domeinen/{domain}', [EducationCatalogController::class, 'updateDomain'])->name('education.domains.update');
        Route::delete('/onderwijsaanbod/domeinen/{domain}', [EducationCatalogController::class, 'destroyDomain'])->name('education.domains.destroy');
        Route::post('/onderwijsaanbod/vakken', [EducationCatalogController::class, 'storeSubject'])->name('education.subjects.store');
        Route::put('/onderwijsaanbod/vakken/{subject}', [EducationCatalogController::class, 'updateSubject'])->name('education.subjects.update');
        Route::delete('/onderwijsaanbod/vakken/{subject}', [EducationCatalogController::class, 'destroySubject'])->name('education.subjects.destroy');

        Route::post('/onderwijsaanbod/graden', [EducationProgramController::class, 'saveDomainGrade'])->name('education.grades.save');
        Route::get('/onderwijsaanbod/opleidingen', [EducationProgramController::class, 'index'])->name('education.programs');
        Route::post('/onderwijsaanbod/opleidingen', [EducationProgramController::class, 'storeProgram'])->name('education.programs.store');
        Route::put('/onderwijsaanbod/opleidingen/{program}', [EducationProgramController::class, 'updateProgram'])->name('education.programs.update');
        Route::post('/onderwijsaanbod/opties', [EducationProgramController::class, 'storeOption'])->name('education.options.store');
        Route::put('/onderwijsaanbod/opties/{option}', [EducationProgramController::class, 'updateOption'])->name('education.options.update');
        Route::post('/onderwijsaanbod/vakprogramma', [EducationProgramController::class, 'storeOffering'])->name('education.offerings.store');
        Route::put('/onderwijsaanbod/vakprogramma/{offering}', [EducationProgramController::class, 'updateOffering'])->name('education.offerings.update');
        Route::post('/onderwijsaanbod/leerjaren', [EducationProgramController::class, 'storeGradeYear'])->name('education.years.store');
        Route::post('/onderwijsaanbod/leerjaren-per-vak', [EducationProgramController::class, 'saveSubjectYearMatrix'])->name('education.subject-years.matrix');
        Route::put('/onderwijsaanbod/leerjaren-per-vak/{subject}', [EducationProgramController::class, 'saveSubjectYears'])->name('education.subject-years.save');
        Route::put('/onderwijsaanbod/leerjaren/{gradeYear}', [EducationProgramController::class, 'updateGradeYear'])->name('education.years.update');

        Route::get('/onderwijsaanbod/import', [Dko3EducationImportController::class, 'form'])->name('education.imports');
        Route::get('/onderwijsaanbod/vakkenwizard', [Dko3SubjectWizardController::class, 'index'])->name('education.wizard.index');
        Route::post('/onderwijsaanbod/vakkenwizard', [Dko3SubjectWizardController::class, 'start'])->middleware('throttle:10,1')->name('education.wizard.start');
        Route::get('/onderwijsaanbod/vakkenwizard/{draft}', [Dko3SubjectWizardController::class, 'show'])->whereNumber('draft')->name('education.wizard.show');
        Route::post('/onderwijsaanbod/vakkenwizard/{draft}/save', [Dko3SubjectWizardController::class, 'save'])->whereNumber('draft')->name('education.wizard.save');
        Route::post('/onderwijsaanbod/vakkenwizard/{draft}/restart', [Dko3SubjectWizardController::class, 'restart'])->whereNumber('draft')->name('education.wizard.restart');
        Route::post('/onderwijsaanbod/vakkenwizard/{draft}/reset-choice', [Dko3SubjectWizardController::class, 'resetChoice'])->whereNumber('draft')->name('education.wizard.resetChoice');
        Route::post('/onderwijsaanbod/vakkenwizard/{draft}/master', [Dko3SubjectWizardController::class, 'createMaster'])->whereNumber('draft')->name('education.wizard.createMaster');
        Route::post('/onderwijsaanbod/vakkenwizard/{draft}/commit', [Dko3SubjectWizardController::class, 'commit'])->whereNumber('draft')->name('education.wizard.commit');
        Route::post('/onderwijsaanbod/vakkenwizard/{draft}/cancel', [Dko3SubjectWizardController::class, 'cancel'])->whereNumber('draft')->name('education.wizard.cancel');
        Route::post('/onderwijsaanbod/import/voorbeeld', [Dko3EducationImportController::class, 'preview'])->name('education.imports.preview');
        Route::post('/onderwijsaanbod/import/bevestig', [Dko3EducationImportController::class, 'commit'])->name('education.imports.commit');
        Route::post('/onderwijsaanbod/import/herstel', [Dko3EducationImportController::class, 'restoreDeleted'])->middleware('throttle:10,1')->name('education.imports.restore');

        Route::post('/leerlingen/bulk', [StudentController::class, 'bulk'])->middleware('throttle:10,1')->name('students.bulk');
        Route::get('/leerlingen', [StudentController::class, 'index'])->name('students.index');
        Route::get('/vaktoewijzingen', [SubjectAssignmentController::class, 'index'])->name('assignments.index');
        Route::get('/lesopdrachten', [StaffTeachingController::class, 'index'])->name('staff-teaching.index');
        Route::get('/vervangingen', [TeachingDelegationController::class, 'index'])->name('delegations.index');
        Route::get('/vervangingen/nieuw', [TeachingDelegationController::class, 'create'])->name('delegations.create');
        Route::post('/vervangingen', [TeachingDelegationController::class, 'store'])->name('delegations.store');
        Route::post('/vervangingen/{delegation}/beeindigen', [TeachingDelegationController::class, 'revoke'])->whereNumber('delegation')->name('delegations.revoke');
        Route::get('/gegevenscontrole', SchoolDataQualityController::class)->name('data-quality.index');
        Route::get('/gegevenscontrole/lesgroepen-herstellen', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'repair'])->name('data-quality.repair');
        Route::post('/gegevenscontrole/lesgroepen-herstellen', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'apply'])->middleware('throttle:10,1,dko3-repair')->name('data-quality.repair.apply');
        Route::get('/gegevenscontrole/lesgegevens-resetten', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'reset'])->name('data-quality.reset');
        Route::post('/gegevenscontrole/lesgegevens-resetten', [\App\Http\Controllers\Dko3LessonMaintenanceController::class,'executeReset'])->middleware('throttle:3,1,dko3-reset')->name('data-quality.reset.execute');
        Route::get('/inloggen-als', TeachingPreviewSelectorController::class)->name('teaching.choose');
        Route::get('/personeel/{user}/lesopdracht', [StaffTeachingController::class, 'show'])->whereNumber('user')->name('staff-teaching.show');
        Route::get('/personeel/{user}/bekijken-als', [MyTeachingController::class, 'preview'])->whereNumber('user')->name('teaching.preview');
        Route::get('/lesgroepen', [LessonGroupController::class, 'index'])->name('lesson-groups.index');
        Route::get('/lesgroepen/nieuw', [LessonGroupController::class, 'create'])->name('lesson-groups.create');
        Route::post('/lesgroepen', [LessonGroupController::class, 'store'])->name('lesson-groups.store');
        Route::get('/lesgroepen/{group}', [LessonGroupController::class, 'show'])->whereNumber('group')->name('lesson-groups.show');
        Route::put('/lesgroepen/{group}', [LessonGroupController::class, 'update'])->whereNumber('group')->name('lesson-groups.update');
        Route::post('/lesgroepen/{group}/leerlingen', [LessonGroupController::class, 'roster'])->whereNumber('group')->name('lesson-groups.roster');
        Route::get('/lesgroepen/{group}/leerling-toevoegen', [LessonGroupController::class, 'addStudent'])->whereNumber('group')->name('lesson-groups.students.add');
        Route::post('/lesgroepen/{group}/leerling-toevoegen', [LessonGroupController::class, 'storeStudent'])->whereNumber('group')->name('lesson-groups.students.store');
        Route::post('/lesgroepen/{group}/archiveren', [LessonGroupController::class, 'archive'])->whereNumber('group')->name('lesson-groups.archive');
        Route::get('/vaktoewijzingen/export', [SubjectAssignmentController::class, 'export'])->middleware('throttle:10,1')->name('assignments.export');
        Route::get('/vaktoewijzingen/nieuw', [SubjectAssignmentController::class, 'form'])->name('assignments.create');
        Route::post('/vaktoewijzingen', [SubjectAssignmentController::class, 'store'])->name('assignments.store');
        Route::post('/vaktoewijzingen/bulk', [SubjectAssignmentController::class, 'bulk'])->name('assignments.bulk');
        Route::get('/vaktoewijzingen/{assignment}', [SubjectAssignmentController::class, 'form'])->whereNumber('assignment')->name('assignments.edit');
        Route::put('/vaktoewijzingen/{assignment}', [SubjectAssignmentController::class, 'update'])->whereNumber('assignment')->name('assignments.update');
        Route::get('/leerlingen/nieuw', [StudentController::class, 'create'])->name('students.create');
        Route::post('/leerlingen', [StudentController::class, 'store'])->name('students.store');
        Route::get('/leerlingen/import', [StudentController::class, 'importForm'])->name('students.import');
        Route::post('/leerlingen/import/voorbeeld', [StudentController::class, 'preview'])->name('students.preview');
        Route::post('/leerlingen/import/bevestig', [StudentController::class, 'commit'])->name('students.commit');
        Route::post('/leerlingen/{student}/vakken', [StudentController::class, 'storeSubjectEnrollment'])->name('students.subjects.store');
        Route::post('/leerlingen/{student}/vakken', [StudentController::class, 'storeSubjectEnrollment'])->name('students.subjects.store');
        Route::put('/leerlingen/vakken/{enrollment}', [StudentController::class, 'updateSubjectEnrollment'])->name('students.subjects.update');
        Route::delete('/leerlingen/vakken/{enrollment}', [StudentController::class, 'destroySubjectEnrollment'])->name('students.subjects.destroy');
        Route::post('/leerlingen/{student}/trajecten', [StudentController::class, 'storeProgramEnrollment'])->name('students.programs.store');
        Route::put('/leerlingen/trajecten/{enrollment}', [StudentController::class, 'updateProgramEnrollment'])->name('students.programs.update');
        Route::get('/leerlingen/{student}', [StudentController::class, 'show'])->whereNumber('student')->name('students.show');
        Route::get('/leerlingen/{student}/bewerken', [StudentController::class, 'edit'])->name('students.edit');
        Route::put('/leerlingen/{student}', [StudentController::class, 'update'])->name('students.update');

        Route::get('/rechten', [PermissionMatrixController::class, 'index'])->name('permissions.index');
        Route::get('/rechten/{school}/gebruikers/{user}', [PermissionMatrixController::class, 'user'])->name('permissions.user');
        Route::put('/rechten/{school}/gebruikers/{user}', [PermissionMatrixController::class, 'updateUser'])->name('permissions.user.update');

        Route::get('/audit', [AccessAuditController::class, 'index'])->name('audit.index');
        Route::get('/audit/mail', [AccessAuditController::class, 'mail'])->name('audit.mail');
        Route::get('/audit/logins', [LoginAuditController::class, 'index'])->name('audit.logins');

        Route::get('/settings', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/test-mail', [PlatformSettingsController::class, 'test'])
            ->middleware('throttle:3,1')->name('settings.test-mail');

        // DKO3-personeelimport met controle en definitieve bevestiging.
        Route::get('/users/import', [Dko3TeacherImportController::class, 'create'])->name('users.import');
        Route::post('/users/import/preview', [Dko3TeacherImportController::class, 'preview'])->name('users.import.preview');
        Route::get('/users/import/review', [Dko3TeacherImportController::class, 'review'])->name('users.import.review');
        Route::post('/users/import/commit', [Dko3TeacherImportController::class, 'commit'])->name('users.import.commit');
        Route::post('/users/bulk', UserBulkController::class)->middleware('throttle:2,1')->name('users.bulk');

        // Centrale personeelsadministratie.
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/archive',[\App\Http\Controllers\StaffArchiveController::class,'archive'])->name('users.archive');
        Route::post('/users/{user}/restore',[\App\Http\Controllers\StaffArchiveController::class,'restore'])->name('users.restore');
        Route::post('/users/{user}/setup-link', [UserController::class, 'sendSetupLink'])->middleware('throttle:3,1')->name('users.setup-link');

        Route::get('/schools/{school}/users', [SchoolMemberController::class, 'index'])->name('schools.users.index');

        Route::get('/schools/{school}/roles', [SchoolRoleController::class, 'index'])->name('schools.roles.index');
        Route::get('/schools/{school}/roles/create', [SchoolRoleController::class, 'create'])->name('schools.roles.create');
        Route::post('/schools/{school}/roles', [SchoolRoleController::class, 'store'])->name('schools.roles.store');
        Route::get('/schools/{school}/roles/{role}/edit', [SchoolRoleController::class, 'edit'])->name('schools.roles.edit');
        Route::put('/schools/{school}/roles/{role}', [SchoolRoleController::class, 'update'])->name('schools.roles.update');
        Route::delete('/schools/{school}/roles/{role}', [SchoolRoleController::class, 'destroy'])->name('schools.roles.destroy');

        Route::get('/schools', [SchoolController::class, 'index'])
            ->name('schools.index');

        Route::get('/schools/create', [SchoolController::class, 'create'])
            ->name('schools.create');

        Route::post('/schools', [SchoolController::class, 'store'])
            ->name('schools.store');

        Route::get('/schools/{school}/edit', [SchoolController::class, 'edit'])
            ->name('schools.edit');

        Route::put('/schools/{school}', [SchoolController::class, 'update'])
            ->name('schools.update');

        Route::delete(
            '/schools/{school}',
            [SchoolController::class, 'destroy']
        )->name('schools.destroy');


        Route::get(
            '/schools/{school}/locations',
            [SchoolLocationController::class, 'index']
        )->name('schools.locations.index');

        Route::get(
            '/schools/{school}/locations/create',
            [SchoolLocationController::class, 'create']
        )->name('schools.locations.create');

        Route::post(
            '/schools/{school}/locations',
            [SchoolLocationController::class, 'store']
        )->name('schools.locations.store');

        Route::get(
            '/schools/{school}/locations/{location}/edit',
            [SchoolLocationController::class, 'edit']
        )->name('schools.locations.edit');

        Route::put(
            '/schools/{school}/locations/{location}',
            [SchoolLocationController::class, 'update']
        )->name('schools.locations.update');

        Route::delete(
            '/schools/{school}/locations/{location}',
            [SchoolLocationController::class, 'destroy']
        )->name('schools.locations.destroy');

        Route::get(
            '/schools/{school}/settings',
            [SchoolSettingsController::class, 'edit']
        )->name('schools.settings.edit');

        Route::put(
            '/schools/{school}/settings',
            [SchoolSettingsController::class, 'update']
        )->name('schools.settings.update');

        Route::get('/schools/{school}/login-preview', function (
            \App\Models\School $school
        ) {
            $school->load('settings');

            return response()
                ->view('auth.login', [
                    'school' => $school,
                ])
                ->header('Cache-Control', 'no-store');
        })->name('schools.login-preview');

    });
