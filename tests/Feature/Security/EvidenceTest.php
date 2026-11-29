<?php

use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\SecurityFlags\Pages\ListSecurityFlags;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\ContentAccess;
use App\Models\SecurityFlag;
use App\Models\SignIn;
use App\Models\User;
use App\Services\Security\SecurityFlags;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Security plan S4/S5: security events in the activity log (role changes included), and the
| evidence export of one account's sign-ins and opened content.
*/

it('logs who gave or removed a role', function () {
    $admin = userWithRole(User::ROLE_ADMIN);
    $user = userWithRole(User::ROLE_STUDENT);
    $this->actingAs($admin, 'web');
    $admin->assignRole(User::ROLE_ADMIN);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['roles' => [Role::findByName(User::ROLE_STAFF)->id]])
        ->call('save')->assertHasNoFormErrors();

    $log = Activity::query()->where('log_name', 'security')->where('event', 'roles_changed')->latest('id')->firstOrFail();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->properties['added'])->toBe([User::ROLE_STAFF])
        ->and($log->properties['removed'])->toBe([User::ROLE_STUDENT]);
});

it('lists security events on their own tab, in words', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    activity('security')->causedBy($student)->performedOn($student)->event('signed_in')->log('sign_in.started');
    activity()->causedBy($student)->log('course.viewed');
    $this->actingAs(userWithRole(User::ROLE_ADMIN), 'web');

    Livewire::test(ListActivities::class)->set('activeTab', 'security')
        ->assertCanSeeTableRecords(Activity::query()->where('log_name', 'security')->get())
        ->assertCanNotSeeTableRecords(Activity::query()->where('description', 'course.viewed')->get())
        ->assertSee(__('activity.sign_in.started'));
});

it('exports one account\'s sign-ins and opened content', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $course = publish(makeCourse(userWithRole(User::ROLE_TEACHER), lessons: 1));
    SignIn::query()->create(['user_id' => $student->id, 'kind' => 'app', 'device_key' => str_repeat('a', 64), 'name' => 'Redmi Note', 'ip' => '41.200.1.2']);
    ContentAccess::query()->create(['user_id' => $student->id, 'course_id' => $course->id, 'lesson_id' => $course->lessons()->first()->id, 'kind' => 'video', 'ip' => '41.200.1.2']);
    $file = 'evidence-'.$student->refCode().'-'.now()->format('Y-m-d').'.csv';

    // From the user's page (admins) and from "Accounts to check" (office staff).
    $this->actingAs(userWithRole(User::ROLE_ADMIN), 'web');
    Livewire::test(EditUser::class, ['record' => $student->getRouteKey()])->callAction('evidence')->assertFileDownloaded($file);

    $flag = app(SecurityFlags::class)->raise($student, SecurityFlag::MANY_NETWORKS, ['networks' => 12]);
    $this->actingAs(userWithRole(User::ROLE_STAFF), 'web');
    Livewire::test(ListSecurityFlags::class)->callTableAction('evidence', $flag)->assertFileDownloaded($file);

    expect(Activity::query()->where('event', 'evidence_exported')->where('subject_id', $student->id)->count())->toBe(2);
});
