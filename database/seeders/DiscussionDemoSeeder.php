<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\ApprovedEmailDomain;
use App\Models\AssistantSource;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Blocker;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CsvImport;
use App\Models\DataRequest;
use App\Models\DeadlineChange;
use App\Models\GithubRepository;
use App\Models\JoinRequest;
use App\Models\LeaveRequest;
use App\Models\Milestone;
use App\Models\PersonalReminder;
use App\Models\ProblemReport;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMessage;
use App\Models\ProjectOwnershipTransfer;
use App\Models\ProjectTaPermission;
use App\Models\RiskEstimate;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionReview;
use App\Models\SupportSession;
use App\Models\TaIssue;
use App\Models\TaReview;
use App\Models\TaTask;
use App\Models\Task;
use App\Models\TaskStatusChange;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\TeamRequest;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Support\PdfTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * The discussion dataset: people, courses, projects and work for every role and every state the app can show.
 *
 *     php artisan db:seed --class=DiscussionDemoSeeder
 *
 * It only adds. Everyone in it has an @qa.milestone.test email (.test addresses can't receive mail), every project has a
 * submission_key that starts with "qa-demo-", and nothing that already exists is changed or deleted. Running it again
 * adds only what is missing, so it never makes duplicates and keeps whatever people did with the data in between.
 *
 * Project dates sit around the demo clock (config/demo.php, October 13 2026). Notifications and announcements are dated
 * from the real day it runs, because the app shows those in real time.
 */
class DiscussionDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public const DOMAIN = 'qa.milestone.test';

    public const KEY = 'qa-demo-';

    /** A GitHub account can't have two hyphens in a row, so this repository and these usernames can't be anybody's. */
    private const REPOSITORY = 'milestone--demo/energy-monitor';

    /** @var array<string, User> by the part of the email before the @ */
    private array $people = [];

    /** @var array<string, Course> */
    private array $courses = [];

    private string $password;

    public function run(): void
    {
        if (app()->environment('production') || ! config('demo.enabled')) {
            throw new RuntimeException('The discussion dataset is for local demos. It never runs in production or with demo accounts turned off.');
        }
        $this->password = Hash::make(config('demo.password'));

        DB::transaction(function () {
            $this->people();
            $this->courses();
            $this->energyMonitor();
            $this->libraryReservations();
            $this->clinicAppointments();
            $this->compilerStudy();
            $this->draftsAndUpcoming();
            $this->finishedProjects();
            $this->independentProjects();
            $this->adminRecords();
            $this->personalRecords();
        });

        // The Admin's lists are kept for a minute; show the new records straight away.
        foreach (['admin.academic', 'admin.figures.accounts'] as $key) {
            cache()->forget($key);
        }
    }

    // ── People ────────────────────────────────────────────────────────────────────────────────────────────────────

    private function people(): void
    {
        // Keep the domains that are approved now: an empty list means "use the ones in config/demo.php".
        if (! ApprovedEmailDomain::exists()) {
            foreach (config('demo.university_domains') as $domain) {
                ApprovedEmailDomain::create(['domain' => strtolower($domain), 'is_active' => true]);
            }
        }
        // Without this the Admin couldn't edit the demo people, because their domain wouldn't be approved.
        ApprovedEmailDomain::firstOrCreate(['domain' => self::DOMAIN], ['is_active' => true]);
        ApprovedEmailDomain::firstOrCreate(['domain' => 'alumni.milestone.test'], ['is_active' => false]);

        foreach (['Student', 'Professor', 'TA', 'Admin'] as $label) {
            Role::firstOrCreate(['name' => strtolower($label)], ['label' => $label]);
        }

        $staff = [
            ['Nadia Kamal', 'Admin', null], ['Hossam Refaat', 'Admin', null], ['Wael Darwish', 'Admin', null, 'deactivated'],
            ['Layla Mansour', 'Professor', 'Software Engineering'], ['Khaled Zaki', 'Professor', 'Computer Science'],
            ['Mariam Shukry', 'Professor', 'Information Systems'], ['Ines Haddad', 'Professor', 'Computer Engineering'],
            ['Samir Nasr', 'Professor', 'Software Engineering', 'deactivated'],
            ['Youssef Gamal', 'TA', null], ['Farida Soliman', 'TA', null], ['Adham Lotfy', 'TA', null], ['Heba Tawfik', 'TA', null],
        ];
        foreach ($staff as $row) {
            $this->person($row[0], $row[1], ['department' => $row[2], 'project_type' => 'miu'], $row[3] ?? 'active');
        }

        $students = [
            'Mazen El Gohary' => 'Software Engineering', 'Malak Sherif' => 'Software Engineering', 'Nourhan Essam' => 'Software Engineering', 'Adam Rizk' => 'Computer Science',
            'Kareem Fouad' => 'Computer Science', 'Jomana Tarek' => 'Software Engineering', 'Marwan Eid' => 'Computer Engineering', 'Sandra Milad' => 'Software Engineering',
            'Fady Girgis' => 'Computer Engineering', 'Reem Osman' => 'Computer Science', 'Amr Hegazy' => 'Software Engineering', 'Farah Shawky' => 'Information Systems',
            'Ismail Badr' => 'Software Engineering', 'Tamer Younis' => 'Computer Science', 'Maya Fahim' => 'Computer Science', 'Zeyad Moussa' => 'Software Engineering',
            'Sherine Lamei' => 'Information Systems', 'Hazem Barakat' => 'Computer Science', 'Nada El Sawy' => 'Information Systems', 'Ali Mahrous' => 'Computer Engineering',
            'Hana Wahba' => 'Computer Science', 'Toka Ramadan' => 'Information Systems', 'Peter Naguib' => 'Computer Science', 'Rowan Adly' => 'Information Systems',
            'Salma Reda' => 'Computer Engineering', 'Seif Nabil' => 'Computer Engineering', 'Lina Aziz' => null, 'Yara Helmy' => 'Information Systems',
            'Bassel Hamdy' => 'Software Engineering', 'Ramy Shaker' => 'Software Engineering', 'Dalia Amer' => 'Computer Science',
        ];
        $number = 0;
        foreach ($students as $name => $program) {
            $number++;
            $this->person($name, 'Student', [
                'student_id' => sprintf('QA-2300%02d', $number), 'program' => $program,
                // Seif only does independent projects. Everyone else is a university student.
                'project_type' => $name === 'Seif Nabil' ? 'independent' : 'miu',
            ], match ($name) {
                'Bassel Hamdy' => 'deactivated', 'Yara Helmy' => 'unverified', 'Ramy Shaker', 'Dalia Amer' => 'deleted', default => 'active',
            });
        }
    }

    private function person(string $name, string $role, array $details, string $state): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $key = Str::slug($first).'.'.Str::slug($last, '');
        $email = $key.'@'.self::DOMAIN;
        $user = User::withTrashed()->where('email', $email)->first();
        if (! $user) {
            if (($details['student_id'] ?? null) && User::withTrashed()->where('student_id', $details['student_id'])->exists()) {
                $details['student_id'] = null; // Somebody real has this number, so leave it theirs.
            }
            $user = $this->add(User::class, [
                'name' => ($role === 'Professor' ? 'Dr. ' : '').$name, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'role' => $role,
                'password' => $this->password, ...$details,
                'status' => $state === 'deactivated' ? 'deactivated' : 'active',
                'deactivated_at' => $state === 'deactivated' ? '2026-04-05 10:00' : null,
                'email_verified_at' => $state === 'unverified' ? null : '2026-09-01 08:00',
                'deleted_at' => $state === 'deleted' ? '2026-09-15 12:00' : null,
                'preferences' => $key === 'reem.osman' ? ['text_size' => '125', 'high_contrast' => true, 'week_start' => 'sunday', 'date_format' => 'M j, Y', 'time_format' => '12h'] : null,
            ], '2026-01-05 09:00');
            $user->roles()->attach(Role::where('name', strtolower($role))->value('id'), ['assigned_at' => '2026-01-05 09:00']);
        }
        $this->people[$key] = $user;
    }

    private function p(string $key): User
    {
        return $this->people[$key];
    }

    // ── Semesters, courses and enrolments ─────────────────────────────────────────────────────────────────────────

    private function courses(): void
    {
        foreach ([
            ['Fall 2025', '2025-09-01', '2025-12-20', 'archived'], ['Spring 2026', '2026-01-12', '2026-05-15', 'completed'],
            ['Fall 2026', '2026-09-01', '2026-12-20', 'active'], ['Spring 2027', '2027-01-11', '2027-05-14', 'upcoming'],
        ] as [$name, $from, $to, $status]) {
            // Only one semester can be active.
            $status = $status === 'active' && Semester::where('status', 'active')->exists() ? 'upcoming' : $status;
            Semester::firstOrCreate(['name' => $name], ['starts_on' => $from, 'ends_on' => $to, 'status' => $status]);
        }

        $courses = [
            // A year-long course outside the semester catalog keeps its own dates, so its deadlines reach into 2027.
            ['GP 401', 'Graduation Project', 'Full year 2026–27', '2026-09-20', '2027-06-10', 'Sunday and Wednesday', 'blue', 40, 3, true,
                ['layla.mansour'], ['youssef.gamal', 'farida.soliman'], [],
                ['mazen.elgohary', 'malak.sherif', 'nourhan.essam', 'adam.rizk', 'kareem.fouad', 'jomana.tarek', 'marwan.eid', 'sandra.milad', 'fady.girgis', 'reem.osman', 'amr.hegazy', 'farah.shawky', 'ismail.badr', 'tamer.younis']],
            ['SWE 310', 'Software Architecture', 'Fall 2026', '2026-09-01', '2026-12-20', 'Monday', 'violet', 30, 3, true,
                ['layla.mansour', 'khaled.zaki'], ['youssef.gamal'], ['Fall 2026' => 'active'],
                ['mazen.elgohary', 'kareem.fouad', 'hana.wahba', 'maya.fahim', 'zeyad.moussa', 'sherine.lamei', 'hazem.barakat', 'nada.elsawy', 'ali.mahrous', 'bassel.hamdy']],
            ['DBS 220', 'Database Design', 'Fall 2026', '2026-09-01', '2026-12-20', 'Tuesday', 'coral', 25, 2, true,
                ['khaled.zaki'], ['farida.soliman', 'youssef.gamal'], ['Fall 2026' => 'active'],
                ['mazen.elgohary', 'toka.ramadan', 'peter.naguib', 'nada.elsawy', 'ali.mahrous', 'reem.osman', 'marwan.eid', 'yara.helmy', 'farah.shawky']],
            // Enrolled students, but nothing published yet.
            ['HCI 330', 'Human-Computer Interaction', 'Fall 2026', '2026-09-01', '2026-12-20', 'Thursday', 'green', 3, 2, true,
                ['layla.mansour', 'mariam.shukry'], [], ['Fall 2026' => 'active'], ['rowan.adly', 'jomana.tarek', 'adam.rizk']],
            // No projects are allowed in this one.
            ['NET 340', 'Computer Networks', 'Fall 2026', '2026-09-01', '2026-12-20', 'Sunday', 'yellow', 30, 0, true,
                ['mariam.shukry'], [], ['Fall 2026' => 'active'], ['rowan.adly', 'salma.reda', 'marwan.eid']],
            // Nobody is enrolled yet.
            ['AIN 415', 'Applied Machine Learning', 'Spring 2027', '2027-01-11', '2027-05-14', null, 'blue', 20, 3, true,
                ['khaled.zaki'], [], ['Spring 2027' => 'active'], []],
            ['SWE 205', 'Object-Oriented Programming', 'Spring 2026', '2026-01-12', '2026-05-15', 'Monday and Thursday', 'violet', 30, 2, true,
                ['khaled.zaki'], [], ['Spring 2026' => 'completed', 'Fall 2025' => 'archived'],
                ['hazem.barakat', 'nada.elsawy', 'sherine.lamei', 'zeyad.moussa', 'maya.fahim', 'bassel.hamdy', 'ramy.shaker']],
            // No longer taught.
            ['CYB 360', 'Security Operations', 'Fall 2025', '2025-09-01', '2025-12-20', null, 'coral', 20, 1, false,
                ['khaled.zaki'], [], ['Fall 2025' => 'archived'], ['ali.mahrous', 'toka.ramadan']],
        ];

        $admin = $this->p('nadia.kamal');
        foreach ($courses as [$code, $name, $semester, $from, $to, $schedule, $tone, $capacity, $allowance, $active, $professors, $tas, $offerings, $students]) {
            $course = Course::where('code', $code)->first();
            if ($course) {
                if (! str_ends_with((string) $course->professor?->email, '@'.self::DOMAIN)) {
                    throw new RuntimeException("The course {$code} already exists and isn’t part of the demo, so nothing was added. Rename one of the two first.");
                }
                $this->courses[$code] = $course;

                continue; // Rosters people changed since the first run stay as they are.
            }
            $course = $this->courses[$code] = $this->add(Course::class, [
                'professor_id' => $this->p($professors[0])->id, 'code' => $code, 'name' => $name, 'semester' => $semester, 'starts_on' => $from, 'ends_on' => $to,
                'schedule' => $schedule, 'tone' => $tone, 'default_capacity' => $capacity, 'project_allowance' => $allowance, 'is_active' => $active,
            ], '2025-08-20 09:00');
            $course->eligibleProfessors()->attach($this->ids($professors));
            foreach (['professor' => $professors, 'ta' => $tas, 'student' => $students] as $role => $keys) {
                $course->members()->attach(array_fill_keys($this->ids($keys), ['role' => $role]));
            }
            foreach ($offerings as $term => $status) {
                $offering = CourseOffering::create(['course_id' => $course->id, 'semester_id' => Semester::where('name', $term)->value('id'), 'capacity' => $capacity,
                    'enrollment_count' => $term === $semester ? count($students) : 0, 'project_allowance' => $allowance, 'status' => $status]);
                $offering->professors()->attach($this->ids($professors));
                $offering->teachingAssistants()->attach(array_fill_keys($this->ids($tas), ['assigned_by' => $admin->id]));
                if ($code === 'DBS 220') {
                    // Heba assisted until the Admin removed her from the course.
                    $offering->teachingAssistants()->attach($this->p('heba.tawfik')->id, ['assigned_by' => $admin->id, 'revoked_at' => '2026-09-20 10:00']);
                }
            }
        }
    }

    // ── Graduation Project: every review state, tasks, blockers, chat, extension, risk and GitHub ──────────────────

    private function energyMonitor(): void
    {
        $project = $this->project('energy-monitor', 'Smart Campus Energy Monitor', 'GP 401', 'layla.mansour', [
            'description' => 'Measure electricity use in campus buildings, show it live, and warn facilities staff when a building uses far more than usual.',
            'goals' => ['Collect readings from at least three buildings', 'Explain and test every technical decision', 'Present a working product to the jury'],
            'total_grade' => 100, 'team_min' => 3, 'team_max' => 4, 'formation_deadline' => '2026-09-26', 'leftover_mode' => 'manual',
        ], [
            ['Project Proposal', '2026-10-04', ['file'], 15, 'Describe the problem, who has it, and what your first release will do.'],
            ['Requirements and Architecture', '2026-10-20', ['file', 'slides'], 25, 'A requirements document and a short presentation of the architecture. Keep the two consistent.'],
            ['Working Prototype', '2027-01-21', ['link', 'github'], 30, 'A deployed prototype and the repository behind it.'],
            ['Final Defence', '2027-05-20', ['file', 'slides'], 30, 'The final report and the slides for the jury.'],
        ], [['Problem and research', 20], ['Technical quality', 40], ['Teamwork', 20], ['Presentation', 20]], '2026-09-20 09:00');
        if (! $project) {
            return;
        }
        $this->participants($project, ['mazen.elgohary', 'malak.sherif', 'nourhan.essam', 'adam.rizk', 'kareem.fouad', 'jomana.tarek', 'marwan.eid', 'sandra.milad', 'fady.girgis', 'reem.osman', 'amr.hegazy', 'farah.shawky', 'ismail.badr']);
        $this->assistant($project, 'youssef.gamal', 'full_review');
        $this->assistant($project, 'farida.soliman', 'comment_only');

        $grid = $this->team($project, 'Grid Watchers', ['mazen.elgohary', 'malak.sherif', 'nourhan.essam', 'adam.rizk'], '2026-09-22 12:00');
        $solar = $this->team($project, 'Solar Sense', ['kareem.fouad', 'jomana.tarek', 'marwan.eid'], '2026-09-23 12:00');
        $power = $this->team($project, 'Power Pulse', ['sandra.milad', 'fady.girgis', 'reem.osman'], '2026-09-24 12:00');
        // Below the minimum of three, so the professor gets a warning. Ismail has no team.
        $watt = $this->team($project, 'Watt Wise', ['amr.hegazy', 'farah.shawky'], '2026-09-25 12:00');
        [$proposal, $architecture, $prototype] = $project->milestones()->get()->all();
        $criteria = $project->criteria()->pluck('id')->all();

        // M1: three graded teams, and one that got an extension and can still submit.
        $this->submission($grid, $proposal, 'Graded', [['mazen.elgohary', '2026-10-02 18:20', [['Document', 'grid-watchers-proposal.pdf']]]], [
            [0, 'youssef.gamal', 'reviewed', '2026-10-05 11:00', 'Clear problem and a realistic first release.'],
            [0, 'layla.mansour', 'finalize', '2026-10-06 13:30', 'Strong start. Name the person who owns testing.', 13.2, array_combine($criteria, [18, 35, 17, 18])],
        ]);
        $this->submission($solar, $proposal, 'Graded', [['kareem.fouad', '2026-10-03 21:05', [['Document', 'solar-sense-proposal.pdf']]]], [
            [0, 'layla.mansour', 'finalize', '2026-10-06 14:10', 'Good idea, but the scope is too wide for one year.', 11.3, array_combine($criteria, [15, 29, 16, 15])],
        ]);
        // Reem's grade differs from her team's, with the reason only she and the staff can read.
        $this->submission($power, $proposal, 'Graded', [['sandra.milad', '2026-10-04 15:45', [['Document', 'power-pulse-proposal.pdf']]]], [
            [0, 'layla.mansour', 'finalize', '2026-10-07 09:30', 'Well researched.', 12.0, array_combine($criteria, [17, 31, 16, 16]),
                [$this->p('reem.osman')->id => ['amount' => 1.5, 'reason' => 'Did the interviews in three buildings alone after a teammate left.']]],
        ]);
        $deadline = TeamDeadline::create(['team_id' => $watt->id, 'milestone_id' => $proposal->id, 'due_at' => '2026-10-16 17:00']);
        $this->add(DeadlineChange::class, ['team_deadline_id' => $deadline->id, 'actor_id' => $this->p('layla.mansour')->id, 'original_due_at' => $proposal->due_at,
            'previous_due_at' => $proposal->due_at, 'new_due_at' => '2026-10-16 17:00', 'reason' => 'Two members left the course in the first week, so the team restarted its proposal.',
            'email_reference' => 'Email from Amr Hegazy, October 3 2026'], '2026-10-03 16:00');

        // M2: one team in each state on the way to a grade.
        $this->submission($grid, $architecture, 'Needs resubmission', [['mazen.elgohary', '2026-10-09 17:30', [['Document', 'grid-watchers-architecture-v1.pdf'], ['Presentation', 'grid-watchers-slides-v1.pdf']]]], [
            [0, 'youssef.gamal', 'reviewed', '2026-10-10 10:15', 'The data flow is good. The diagram is missing the alert service.'],
            [0, 'layla.mansour', 'resubmit', '2026-10-11 12:00', 'Add the alert service and explain why you chose a message queue. Everything else is ready.'],
        ]);
        $this->submission($solar, $architecture, 'TA reviewed', [['kareem.fouad', '2026-10-11 19:40', [['Document', 'solar-sense-architecture.pdf'], ['Presentation', 'solar-sense-slides.pdf']]]], [
            [0, 'farida.soliman', 'comment', '2026-10-12 09:10', 'The page numbers on the requirements table don’t match the contents page.'],
            [0, 'youssef.gamal', 'reviewed', '2026-10-12 15:20', 'Complete. I checked each requirement against the architecture.'],
        ]);
        // Version 2 after a request for changes, waiting for the professor.
        $this->submission($power, $architecture, 'Submitted', [
            ['sandra.milad', '2026-10-08 13:00', [['Document', 'power-pulse-architecture-v1.pdf'], ['Presentation', 'power-pulse-slides-v1.pdf']]],
            ['sandra.milad', '2026-10-12 20:30', [['Document', 'power-pulse-architecture-v2.pdf'], ['Presentation', 'power-pulse-slides-v2.pdf']]],
        ], [[0, 'layla.mansour', 'resubmit', '2026-10-09 11:45', 'The security section is empty. Please add it and submit again.']]);
        // A draft version 2 that Grid Watchers saved but haven't sent.
        $draft = $this->add(SubmissionDraft::class, ['team_id' => $grid->id, 'milestone_id' => $architecture->id, 'submitter_id' => $this->p('mazen.elgohary')->id, 'links' => []], '2026-10-12 22:10');
        foreach ([['Document', 'grid-watchers-architecture-v2.pdf'], ['Presentation', 'grid-watchers-slides-v2.pdf']] as [$label, $name]) {
            $draft->files()->create(['label' => $label, ...$this->file($name)]);
        }

        // The board: every column, priority and flag.
        $board = $this->tasks($grid, 'layla.mansour', [
            ['Interview facilities staff', 'nourhan.essam', 'done', 'high', '2026-10-01 17:00', []],
            ['Compare sensor suppliers', 'adam.rizk', 'done', 'medium', '2026-10-07 17:00', []],
            ['Draw the alert service', 'malak.sherif', 'in_progress', 'high', '2026-10-15 17:00', ['changes_requested' => true, 'description' => 'Professor Mansour asked for this in her review of version 1.']],
            ['Write the data model', 'mazen.elgohary', 'in_review', 'high', '2026-10-14 17:00', []],
            ['Collect a week of sample readings', 'adam.rizk', 'in_progress', 'medium', '2026-10-11 17:00', ['blocked' => true, 'blocked_reason' => 'The sensor gateway in Building B is offline.']],
            ['List the security requirements', 'nourhan.essam', 'to_do', 'medium', '2026-10-12 17:00', []],
            ['Prepare the architecture slides', 'mazen.elgohary', 'to_do', 'medium', '2026-10-18 17:00', []],
            ['Choose a chart library', null, 'to_do', 'low', '2026-10-25 17:00', []],
        ]);
        $sub = $this->tasks($grid, 'mazen.elgohary', [['Proofread the slides', 'malak.sherif', 'to_do', 'low', '2026-10-17 12:00', ['official' => false, 'parent_id' => $board['Prepare the architecture slides']->id]]]);
        $this->tasks($solar, 'youssef.gamal', [
            ['Build the panel simulator', 'kareem.fouad', 'in_progress', 'high', '2026-10-19 17:00', []],
            ['Write the requirements table', 'jomana.tarek', 'done', 'high', '2026-10-09 17:00', []],
            ['Design the dashboard', 'marwan.eid', 'in_review', 'medium', '2026-10-15 17:00', []],
        ]);
        $power7 = $this->tasks($power, 'layla.mansour', [
            ['Interview building managers', 'tamer.younis', 'done', 'high', '2026-09-30 17:00', []],
            ['Add the security section', 'sandra.milad', 'done', 'high', '2026-10-12 17:00', []],
            ['Estimate the server costs', 'fady.girgis', 'to_do', 'low', '2026-10-22 17:00', []],
            ['Draw the deployment diagram', 'reem.osman', 'in_progress', 'medium', '2026-10-16 17:00', []],
        ]);
        $this->tasks($watt, 'layla.mansour', [
            ['Write the proposal', 'amr.hegazy', 'in_progress', 'high', '2026-10-08 17:00', []],
            ['Find two research papers', 'farah.shawky', 'to_do', 'medium', '2026-10-06 17:00', []],
        ]);

        $alert = $board['Draw the alert service'];
        $this->comment($alert, 'layla.mansour', 'Show what happens when a message can’t be delivered.', '2026-10-11 12:05');
        $this->comment($alert, 'malak.sherif', '@Youssef should the retry queue be on the same diagram?', '2026-10-12 10:30');
        $this->comment($alert, 'youssef.gamal', 'Yes, one diagram is easier to follow.', '2026-10-12 11:15');
        $this->comment($power7['Interview building managers'], 'tamer.younis', 'All three managers agreed to share their monthly bills.', '2026-09-30 15:00');
        Attachment::forceCreate(['task_id' => $board['Compare sensor suppliers']->id, 'project_id' => $project->id, 'uploader_id' => $this->p('adam.rizk')->id, 'label' => 'task',
            ...$this->file('sensor-suppliers.csv'), 'created_at' => '2026-10-06 14:00']);

        // One blocker for each category and status.
        foreach ([
            [$grid, 'Collect a week of sample readings', 'adam.rizk', 'technical', 'The sensor gateway in Building B is offline, so there are no readings since Thursday.', 'open', null],
            [$grid, null, 'nourhan.essam', 'resources', 'We need access to the electrical room to install the second sensor.', 'acknowledged', 'I asked facilities for a key. You should have it this week.'],
            [$solar, null, 'jomana.tarek', 'academic', 'We’re not sure whether a simulator counts as a prototype for M3.', 'resolved', 'It does, as long as one panel sends real readings.'],
            [$watt, 'Write the proposal', 'amr.hegazy', 'team', 'Only two of us are left, and we can’t cover both hardware and software.', 'open', null],
            [$power, null, 'fady.girgis', 'other', 'Our meeting room booking was cancelled for the whole month of October.', 'resolved', 'Use lab C2 on Wednesdays.'],
        ] as [$team, $task, $who, $category, $text, $status, $answer]) {
            $taskId = $task ? Task::where('team_id', $team->id)->where('title', $task)->value('id') : null;
            $this->add(Blocker::class, ['team_id' => $team->id, 'task_id' => $taskId, 'reported_by' => $this->p($who)->id, 'category' => $category, 'description' => $text, 'status' => $status,
                'response' => $answer, 'responded_by' => $answer ? $this->p('youssef.gamal')->id : null, 'responded_at' => $answer ? '2026-10-12 14:00' : null,
                'resolved_at' => $status === 'resolved' ? '2026-10-12 14:00' : null], '2026-10-11 10:00');
            if ($taskId && $status !== 'resolved') {
                Task::whereKey($taskId)->update(['blocked' => true, 'blocked_reason' => Str::limit($text, 250)]);
            }
        }

        foreach ([
            [$grid->id, 'mazen.elgohary', 'Version 1 is in. Can everyone read the feedback before tomorrow’s meeting?', '2026-10-11 12:40', false],
            [$grid->id, 'malak.sherif', 'Read it. I’m adding the alert service now.', '2026-10-11 13:05', false],
            [$grid->id, 'youssef.gamal', 'Send me the new diagram before you resubmit and I’ll check it.', '2026-10-12 09:00', false],
            [$solar->id, 'kareem.fouad', 'The simulator runs. Who can test it tonight?', '2026-10-12 18:00', false],
            [null, 'layla.mansour', 'M2 closes on October 20 at 5 PM for every team. Email me with a reason if you need more time.', '2026-10-12 08:30', true],
        ] as [$teamId, $who, $body, $at, $broadcast]) {
            $this->add(ProjectMessage::class, ['project_id' => $project->id, 'team_id' => $teamId, 'user_id' => $this->p($who)->id, 'body' => $body, 'broadcast' => $broadcast], $at);
        }

        // Leave requests: waiting, approved (Tamer isn't on a team any more), rejected and withdrawn.
        foreach ([
            [$grid, 'adam.rizk', 'My lab times changed and I can’t make any of the team meetings.', 'pending', '2026-10-12 16:00', null],
            [$power, 'tamer.younis', 'I’m dropping the graduation project this year for health reasons.', 'approved', '2026-10-01 09:00', '2026-10-02 10:00'],
            [$solar, 'marwan.eid', 'I’d rather work with my friends in another team.', 'rejected', '2026-09-28 09:00', '2026-09-29 10:00'],
            [$power, 'fady.girgis', 'I thought I had to repeat a course, but it was a mistake.', 'withdrawn', '2026-09-27 09:00', null],
        ] as [$team, $who, $reason, $status, $at, $decided]) {
            $this->add(LeaveRequest::class, ['team_id' => $team->id, 'user_id' => $this->p($who)->id, 'reason' => $reason, 'status' => $status,
                'decided_by' => $decided ? $this->p('layla.mansour')->id : null, 'decided_at' => $decided], $at);
        }

        // The TA's own tasks, reviews and issues, in every status.
        $youssef = $this->p('youssef.gamal');
        foreach ([
            ['Check the M2 diagrams against the requirements', $grid, 'high', 'in_progress', '2026-10-14 12:00'], ['Book the lab for the sensor demo', null, 'medium', 'open', '2026-10-21 12:00'],
            ['Collect the signed proposals', null, 'low', 'completed', '2026-10-06 12:00'], ['Arrange a visit to the power station', $solar, 'low', 'cancelled', null],
        ] as [$title, $team, $priority, $status, $due]) {
            $this->add(TaTask::class, ['project_id' => $project->id, 'team_id' => $team?->id, 'created_by' => $youssef->id, 'title' => $title, 'description' => 'For '.($team->name ?? 'every team').' on '.$project->title.'.',
                'priority' => $priority, 'status' => $status, 'due_at' => $due], '2026-10-05 09:00');
        }
        foreach ([
            [$grid, $architecture, 'youssef.gamal', 'full_review', 'The alert service is missing from the diagram.', 'resubmission_requested', 'submitted'],
            [$solar, $architecture, 'youssef.gamal', 'full_review', 'Complete and consistent.', 'reviewed', 'submitted'],
            [$power, $architecture, 'youssef.gamal', 'full_review', 'Version 2 has a security section. Still checking the encryption part.', null, 'draft'],
            [$solar, $architecture, 'farida.soliman', 'comment_only', 'Fix the page numbers in the requirements table.', null, 'submitted'],
        ] as [$team, $milestone, $ta, $permission, $feedback, $outcome, $status]) {
            $this->add(TaReview::class, ['project_id' => $project->id, 'milestone_id' => $milestone->id, 'team_id' => $team->id, 'ta_id' => $this->p($ta)->id, 'permission_snapshot' => $permission,
                'feedback' => $feedback, 'outcome' => $outcome, 'status' => $status, 'submitted_at' => $status === 'submitted' ? '2026-10-12 15:20' : null], '2026-10-12 15:00');
        }
        foreach ([
            [$watt, 'youssef.gamal', 'Watt Wise has only two members', 'They’re below the minimum of three and behind on M1.', 'high', 'open'],
            [$grid, 'youssef.gamal', 'Sensor gateway offline in Building B', 'Facilities were told on Thursday and haven’t answered.', 'high', 'in_progress'],
            [null, 'farida.soliman', 'The rubric doesn’t mention the presentation length', 'Two teams asked how long they have.', 'low', 'reviewing'],
            [$solar, 'farida.soliman', 'Duplicate contact in the team sheet', 'Marwan was listed twice.', 'medium', 'resolved'],
        ] as [$team, $ta, $title, $text, $priority, $status]) {
            $issue = $this->add(TaIssue::class, ['project_id' => $project->id, 'team_id' => $team?->id, 'reported_by' => $this->p($ta)->id, 'title' => $title, 'description' => $text,
                'priority' => $priority, 'status' => $status, 'resolved_at' => $status === 'resolved' ? '2026-10-10 10:00' : null], '2026-10-09 10:00');
            if ($status === 'in_progress') {
                $issue->comments()->create(['user_id' => $this->p('layla.mansour')->id, 'body' => 'I’ll call facilities today.']);
            }
        }

        // Saved estimates for Risk Radar, one for each level and one without enough data. "Refresh" replaces them.
        foreach ([
            [$watt, 'high', .78, ['overdue_tasks' => 2, 'remaining_days' => 100.3, 'unresolved_blockers' => 1, 'progress' => 0, 'recent_activity' => 1], 'overdue_tasks', '2 overdue tasks'],
            [$grid, 'medium', .44, ['overdue_tasks' => 2, 'remaining_days' => 100.3, 'unresolved_blockers' => 1, 'progress' => .22, 'recent_activity' => 5], 'unresolved_blockers', '1 unresolved blocker'],
            [$power, 'low', .17, ['overdue_tasks' => 0, 'remaining_days' => 100.3, 'unresolved_blockers' => 0, 'progress' => .5, 'recent_activity' => 4], 'progress', '50% of tasks done'],
            [$solar, null, null, [], null, null],
        ] as [$team, $level, $probability, $signals, $feature, $why]) {
            $this->add(RiskEstimate::class, ['team_id' => $team->id, 'milestone_id' => $prototype->id, 'state' => $level ? 'available' : 'insufficient_data', 'level' => $level, 'probability' => $probability,
                'signals' => $signals, 'factors' => $feature ? [['feature' => $feature, 'description' => $why, 'log_odds_contribution' => .9]] : [], 'model_version' => $level ? 'demo-sample' : null], '2026-10-13 08:00');
        }

        // Sample commits beside the milestones. Reading GitHub for real needs a real repository.
        $repository = $this->add(GithubRepository::class, ['team_id' => $grid->id, 'linked_by' => $this->p('mazen.elgohary')->id, 'name' => self::REPOSITORY, 'branch' => 'main', 'private' => false, 'synced_at' => '2026-10-13 08:00'], '2026-09-28 12:00');
        foreach ([
            'mazen.elgohary' => ['mazen--demo', [['Set up the project', '2026-09-28 13:00'], ['Read the first sensor', '2026-10-03 20:10'], ['Store readings in the database', '2026-10-08 18:45'], ['Show live readings on a chart', '2026-10-12 21:30']]],
            'malak.sherif' => ['malak--demo', [['Add the building list', '2026-10-02 16:20'], ['Send an alert when usage is high', '2026-10-12 19:05']]],
            'adam.rizk' => ['adam--demo', [['Import readings from a CSV file', '2026-10-07 11:30']]],
        ] as $who => [$username, $commits]) {
            $person = $repository->contributors()->create(['user_id' => $this->p($who)->id, 'username' => $username, 'commits' => count($commits), 'last_commit_at' => end($commits)[1]]);
            foreach ($commits as [$message, $at]) {
                $person->history()->create(['sha' => sha1($username.$message), 'message' => $message, 'committed_at' => $at]);
            }
        }

        foreach ([
            ['sandra.milad', $power, 'submission.submitted', 'submitted M2 Requirements and Architecture, version 2', '2026-10-12 20:30'],
            ['adam.rizk', $grid, 'team.leave_requested', 'asked to leave Grid Watchers', '2026-10-12 16:00'],
            ['youssef.gamal', $solar, 'review.reviewed', 'reviewed M2 Requirements and Architecture', '2026-10-12 15:20'],
            ['kareem.fouad', $solar, 'submission.submitted', 'submitted M2 Requirements and Architecture, version 1', '2026-10-11 19:40'],
            ['layla.mansour', $grid, 'review.resubmit', 'asked Grid Watchers to resubmit M2', '2026-10-11 12:00'],
            ['layla.mansour', $power, 'team.member_removed', 'approved Tamer Younis’s request to leave Power Pulse', '2026-10-02 10:00'],
        ] as [$who, $team, $action, $text, $at]) {
            $this->audit($who, $action, $project, $at, ['project_id' => $project->id, 'team' => $team->name, 'text' => $text]);
        }
    }

    // ── Software Architecture: no rubric, full teams, a late submission and a team without a leader ────────────────

    private function libraryReservations(): void
    {
        $project = $this->project('library-reservations', 'Library Reservation Platform', 'SWE 310', 'layla.mansour', [
            'description' => 'Split one large library system into services, and let students reserve books, rooms and laptops.',
            'goals' => ['Draw clear boundaries between services', 'Keep working when one service is down'],
            'total_grade' => 50, 'team_min' => 2, 'team_max' => 3, 'formation_deadline' => '2026-09-18', 'leftover_mode' => 'auto',
        ], [
            ['Domain Model', '2026-10-01', ['file'], 30, 'The main concepts and how they relate.'],
            ['Service Design', '2026-11-05', ['file', 'images'], 30, 'The services, what each one owns, and a diagram.'],
            ['Final Demo', '2026-12-10', ['link', 'github'], 40, 'A link to the running system and its repository.'],
        ], [], '2026-09-05 09:00');
        if (! $project) {
            return;
        }
        $this->participants($project, ['mazen.elgohary', 'kareem.fouad', 'maya.fahim', 'zeyad.moussa', 'sherine.lamei', 'hazem.barakat', 'nada.elsawy', 'ali.mahrous']);
        $this->assistant($project, 'youssef.gamal', 'full_review');
        $one = $this->team($project, 'Team 1', ['maya.fahim', 'zeyad.moussa', 'mazen.elgohary'], '2026-09-12 12:00'); // full
        $two = $this->team($project, 'Team 2', ['sherine.lamei', 'hazem.barakat', 'nada.elsawy'], '2026-09-13 12:00');
        $three = $this->team($project, 'Team 3', ['kareem.fouad', 'ali.mahrous'], '2026-09-18 17:00', leader: false);
        [$domain] = $project->milestones()->get()->all();

        $this->submission($one, $domain, 'Approved', [['maya.fahim', '2026-09-30 22:15', [['Document', 'team-1-domain-model.pdf']]]], [
            [0, 'layla.mansour', 'approve', '2026-10-05 10:00', 'Approved. The grade follows after I’ve read every team.'],
        ]);
        $this->submission($two, $domain, 'Graded', [['sherine.lamei', '2026-10-01 09:00', [['Document', 'team-2-domain-model.pdf']]]], [
            [0, 'layla.mansour', 'finalize', '2026-10-06 10:00', 'Excellent boundaries.', 14.5],
        ]);
        // Sent after the deadline, from before Kareem stopped leading the team.
        $this->submission($three, $domain, 'Submitted', [['kareem.fouad', '2026-10-02 01:20', [['Document', 'team-3-domain-model.pdf']]]]);

        $this->tasks($one, 'layla.mansour', [
            ['Define the reservation service', 'maya.fahim', 'in_progress', 'high', '2026-10-20 17:00', []],
            ['Define the notification service', 'zeyad.moussa', 'to_do', 'medium', '2026-10-24 17:00', []],
            ['Map the old database', 'mazen.elgohary', 'to_do', 'medium', '2026-10-21 17:00', []],
        ]);
        $this->tasks($two, 'youssef.gamal', [['Sketch the service diagram', 'hazem.barakat', 'in_progress', 'medium', '2026-10-23 17:00', []], ['Agree on the event names', 'nada.elsawy', 'done', 'low', '2026-10-10 17:00', []]]);
        $this->audit('layla.mansour', 'review.finalize', $project, '2026-10-06 10:00', ['project_id' => $project->id, 'team' => 'Team 2', 'text' => 'graded M1 Domain Model']);
    }

    // ── Database Design: teams are still forming ──────────────────────────────────────────────────────────────────

    private function clinicAppointments(): void
    {
        $project = $this->project('clinic-appointments', 'Clinic Appointments Database', 'DBS 220', 'khaled.zaki', [
            'description' => 'Design the database for a clinic with three branches, from the first diagram to fast queries.',
            'goals' => ['Reach third normal form and explain any exception'],
            'total_grade' => 40, 'team_min' => 2, 'team_max' => 3, 'formation_deadline' => '2026-10-20', 'leftover_mode' => 'auto',
        ], [
            ['ER Diagram', '2026-11-01', ['file', 'images'], 25, null], ['Normalised Schema', '2026-11-22', ['file'], 35, null], ['Queries and Report', '2026-12-13', ['file', 'github'], 40, null],
        ], [['Design', 20], ['Queries', 12], ['Report', 8]], '2026-10-01 09:00');
        if (! $project) {
            return;
        }
        // Nobody was picked one by one, so the whole course takes part.
        $this->assistant($project, 'farida.soliman', 'full_review');
        $this->assistant($project, 'youssef.gamal', 'comment_only');
        ProjectTaPermission::create(['project_id' => $project->id, 'ta_id' => $this->p('heba.tawfik')->id, 'permission' => 'comment_only', 'assigned_by' => $this->p('khaled.zaki')->id, 'revoked_at' => '2026-10-05 10:00']);
        $this->team($project, 'Team 1', ['toka.ramadan', 'peter.naguib', 'nada.elsawy'], '2026-10-06 12:00'); // full
        $this->team($project, 'Team 2', ['reem.osman', 'marwan.eid'], '2026-10-08 12:00', leader: false);

        foreach ([
            ['peter.naguib', 'toka.ramadan', 'accepted', '2026-10-05'], ['nada.elsawy', 'toka.ramadan', 'accepted', '2026-10-06'], ['marwan.eid', 'reem.osman', 'accepted', '2026-10-08'],
            ['farah.shawky', 'toka.ramadan', 'declined', '2026-10-07'], ['yara.helmy', 'reem.osman', 'withdrawn', '2026-10-08'],
            ['ali.mahrous', 'toka.ramadan', 'pending', '2026-10-11'], ['ali.mahrous', 'reem.osman', 'pending', '2026-10-11'],
            // Farah has five waiting requests, the most allowed.
            ['farah.shawky', 'ali.mahrous', 'pending', '2026-10-12'], ['farah.shawky', 'reem.osman', 'pending', '2026-10-12'], ['farah.shawky', 'marwan.eid', 'pending', '2026-10-12'],
            ['farah.shawky', 'peter.naguib', 'pending', '2026-10-12'], ['farah.shawky', 'mazen.elgohary', 'pending', '2026-10-12'],
        ] as [$from, $to, $status, $day]) {
            $this->add(TeamRequest::class, ['project_id' => $project->id, 'sender_id' => $this->p($from)->id, 'recipient_id' => $this->p($to)->id, 'status' => $status,
                'responded_at' => $status === 'pending' ? null : $day.' 18:00'], $day.' 11:00');
        }
        $this->audit('toka.ramadan', 'team.request_accepted', $project, '2026-10-06 18:00', ['project_id' => $project->id, 'team' => 'Team 1', 'text' => 'accepted Nada El Sawy into Team 1']);
    }

    // ── A project with one student ────────────────────────────────────────────────────────────────────────────────

    private function compilerStudy(): void
    {
        $project = $this->project('compiler-study', 'Compiler Optimisation Study', 'SWE 310', 'khaled.zaki', [
            'description' => 'An individual study of how three compiler optimisations change the speed of real programs.',
            'goals' => ['Measure before you explain'], 'total_grade' => 20, 'team_min' => 1, 'team_max' => 1, 'formation_deadline' => '2026-09-15', 'leftover_mode' => 'manual',
        ], [['Reading Report', '2026-10-05', ['file'], 40, null], ['Benchmark Results', '2026-10-30', ['file'], 60, null]], [['Analysis', 12], ['Writing', 8]], '2026-09-08 09:00');
        if (! $project) {
            return;
        }
        $this->participants($project, ['hana.wahba']);
        $team = $this->team($project, 'Team 1', ['hana.wahba'], '2026-09-10 12:00');
        [$reading] = $project->milestones()->get()->all();
        $this->submission($team, $reading, 'Graded', [['hana.wahba', '2026-10-04 12:00', [['Document', 'reading-report.pdf']]]], [
            [0, 'khaled.zaki', 'finalize', '2026-10-08 12:00', 'Precise and well written.', 7.6, array_combine($project->criteria()->pluck('id')->all(), [11.5, 7.5])],
        ]);
        $this->tasks($team, 'khaled.zaki', [['Run the benchmarks', 'hana.wahba', 'in_progress', 'high', '2026-10-20 17:00', []], ['Pick the test programs', 'hana.wahba', 'done', 'medium', '2026-10-10 17:00', []]]);
    }

    // ── Drafts, an upcoming project without students, and a deleted draft ─────────────────────────────────────────

    private function draftsAndUpcoming(): void
    {
        $this->project('kiosk-draft', 'Accessible Kiosk Redesign', 'HCI 330', 'layla.mansour', ['status' => 'draft', 'leftover_mode' => 'auto'], [], [], '2026-10-09 10:00');

        $this->project('crop-images', 'Crop Disease Image Classifier', 'AIN 415', 'khaled.zaki', [
            'status' => 'draft', 'description' => 'Train and test a model that recognises diseases in photos of leaves.', 'goals' => ['Report where the model is wrong'],
            'total_grade' => 60, 'team_min' => 2, 'team_max' => 4, 'formation_deadline' => '2027-01-25', 'leftover_mode' => 'auto',
        ], [['Dataset Review', '2027-02-15', ['file'], 30, null], ['Model and Report', '2027-04-26', ['file', 'github'], 70, null]], [['Method', 35], ['Report', 25]], '2026-10-10 10:00');

        $this->project('demand-forecast', 'Retail Demand Forecasting', 'AIN 415', 'khaled.zaki', [
            'description' => 'Predict next week’s sales for a chain of small shops, and explain each prediction to its manager.', 'goals' => ['Beat a simple average'],
            'total_grade' => 40, 'team_min' => 2, 'team_max' => 3, 'formation_deadline' => '2027-01-28', 'leftover_mode' => 'auto',
        ], [['Baseline', '2027-02-22', ['file'], 40, null], ['Final Model', '2027-05-03', ['file', 'link'], 60, null]], [], '2026-10-12 10:00');

        $deleted = $this->project('chatbot-draft', 'Chatbot for Course Questions', 'SWE 310', 'layla.mansour', ['status' => 'draft', 'leftover_mode' => 'auto', 'description' => 'An early idea that was replaced.'], [], [], '2026-09-02 10:00');
        $deleted?->forceFill(['deleted_at' => '2026-10-01 10:00'])->save();
    }

    // ── Completed and archived projects ───────────────────────────────────────────────────────────────────────────

    private function finishedProjects(): void
    {
        $parking = $this->project('campus-parking', 'Campus Parking Finder', 'SWE 205', 'khaled.zaki', [
            'description' => 'Show which campus car parks have free places.', 'goals' => ['Practise clean object-oriented design'], 'total_grade' => 30, 'team_min' => 2, 'team_max' => 3,
            'formation_deadline' => '2026-01-30', 'leftover_mode' => 'auto', 'status' => 'completed', 'completed_at' => '2026-05-20 12:00', 'retention_until' => '2027-05-20 12:00',
        ], [['Class Design', '2026-03-01', ['file'], 40, null], ['Working Application', '2026-05-05', ['file', 'github'], 60, null]], [['Design', 15], ['Code', 15]], '2026-01-20 09:00');
        if ($parking) {
            $one = $this->team($parking, 'Team 1', ['hazem.barakat', 'nada.elsawy', 'ramy.shaker'], '2026-01-25 12:00');
            $two = $this->team($parking, 'Team 2', ['sherine.lamei', 'bassel.hamdy'], '2026-01-26 12:00');
            [$design, $application] = $parking->milestones()->get()->all();
            $criteria = $parking->criteria()->pluck('id')->all();
            foreach ([[$one, 'hazem.barakat', [13, 12], [14, 13]], [$two, 'sherine.lamei', [12, 11], [10, 12]]] as [$team, $leader, $first, $second]) {
                foreach ([[$design, $first, 12, '2026-02-28 16:00', '2026-03-06 10:00'], [$application, $second, 18, '2026-05-04 16:00', '2026-05-12 10:00']] as [$milestone, $scores, $maximum, $sent, $graded]) {
                    $this->submission($team, $milestone, 'Graded', [[$leader, $sent, [['Document', Str::slug($team->name.' '.$milestone->name).'.pdf']]]], [
                        [0, 'khaled.zaki', 'finalize', $graded, 'Good work.', round(array_sum($scores) / 30 * $maximum, 1), array_combine($criteria, $scores)],
                    ]);
                }
            }
            $this->tasks($one, 'khaled.zaki', [['Write the unit tests', 'ramy.shaker', 'done', 'medium', '2026-04-20 17:00', []], ['Draw the class diagram', 'nada.elsawy', 'done', 'high', '2026-02-20 17:00', []]]);
            $this->tasks($two, 'khaled.zaki', [['Build the car park list', 'bassel.hamdy', 'done', 'high', '2026-04-10 17:00', []]]);
            // Dr. Samir left in the middle of the semester, so the Admin gave the project to Dr. Khaled.
            $this->add(ProjectOwnershipTransfer::class, ['project_id' => $parking->id, 'from_professor_id' => $this->p('samir.nasr')->id, 'to_professor_id' => $this->p('khaled.zaki')->id,
                'transferred_by' => $this->p('nadia.kamal')->id, 'reason' => 'Dr. Samir Nasr left the university in the middle of the semester.'], '2026-04-02 09:00');
            $this->audit('nadia.kamal', 'project.transferred', $parking, '2026-04-02 09:00', ['reason' => 'Dr. Samir Nasr left the university in the middle of the semester.']);
            $this->audit('khaled.zaki', 'project.completed', $parking, '2026-05-20 12:00', ['retention_until' => '2027-05-20']);
        }

        $inventory = $this->project('inventory-tracker', 'Workshop Inventory Tracker', 'SWE 205', 'khaled.zaki', [
            'description' => 'Keep track of tools borrowed from the engineering workshop.', 'total_grade' => 30, 'team_min' => 2, 'team_max' => 3, 'formation_deadline' => '2025-09-20', 'leftover_mode' => 'auto',
            'status' => 'archived', 'completed_at' => '2026-01-20 12:00', 'retention_until' => '2027-01-20 12:00', 'archived_at' => '2026-02-01 12:00',
        ], [['Final Application', '2025-12-10', ['file'], 100, null]], [], '2025-09-10 09:00');
        if ($inventory) {
            $team = $this->team($inventory, 'Team 1', ['zeyad.moussa', 'maya.fahim'], '2025-09-15 12:00');
            $this->submission($team, $inventory->milestones()->first(), 'Graded', [['zeyad.moussa', '2025-12-09 12:00', [['Document', 'inventory-tracker.pdf']]]], [[0, 'khaled.zaki', 'finalize', '2025-12-18 12:00', 'Complete and easy to use.', 27.0]]);
        }

        // Its one year of retention is over, so the Admin may delete it.
        $logs = $this->project('intrusion-logs', 'Network Intrusion Log Viewer', 'CYB 360', 'khaled.zaki', [
            'description' => 'Search firewall logs for unusual sign-ins.', 'total_grade' => 25, 'team_min' => 2, 'team_max' => 2, 'formation_deadline' => '2025-09-25', 'leftover_mode' => 'auto',
            'status' => 'archived', 'completed_at' => '2025-12-08 12:00', 'retention_until' => '2026-12-08 12:00', 'archived_at' => '2025-12-15 12:00',
        ], [['Log Viewer', '2025-12-01', ['file'], 100, null]], [], '2025-09-12 09:00');
        if ($logs) {
            $team = $this->team($logs, 'Team 1', ['ali.mahrous', 'toka.ramadan'], '2025-09-20 12:00');
            $this->submission($team, $logs->milestones()->first(), 'Graded', [['ali.mahrous', '2025-11-30 12:00', [['Document', 'log-viewer.pdf']]]], [[0, 'khaled.zaki', 'finalize', '2025-12-05 12:00', null, 21.5]]);
        }
    }

    // ── Independent projects ──────────────────────────────────────────────────────────────────────────────────────

    private function independentProjects(): void
    {
        $buddy = $this->independent('study-buddy', 'Study Buddy Matcher', 'kareem.fouad', 'Match students who take the same courses and are free at the same time.', ['mazen.elgohary', 'jomana.tarek'], '2026-09-25 10:00', 'QAS-4M7B');
        if ($buddy) {
            $team = $buddy->teams()->first();
            $this->tasks($team, 'kareem.fouad', [
                ['Design the matching rules', 'kareem.fouad', 'done', 'high', '2026-10-05 17:00', []], ['Build the sign-up form', 'mazen.elgohary', 'in_review', 'medium', '2026-10-14 17:00', []],
                ['Test with ten students', 'jomana.tarek', 'to_do', 'medium', '2026-10-23 17:00', []], ['Write the privacy note', null, 'to_do', 'low', '2026-10-25 17:00', []],
                ['Survey thirty students', 'salma.reda', 'done', 'medium', '2026-10-03 17:00', []],
            ]);
            $this->comment(Task::where('team_id', $team->id)->where('title', 'Survey thirty students')->first(), 'salma.reda', 'Thirty-four answers. Most people want to study in the evening.', '2026-10-03 16:00');
            foreach ([
                ['jomana.tarek', 'accepted', '2026-09-26', '2026-09-27'], ['adam.rizk', 'declined', '2026-09-26', '2026-09-28'], ['zeyad.moussa', 'expired', '2026-10-01', '2026-10-08'],
                ['farah.shawky', 'pending', '2026-10-11', null], ['omar.fathy', 'cancelled', '2026-10-02', '2026-10-04'], // Omar Fathy has no account.
            ] as [$who, $status, $sent, $answered]) {
                $this->add(ProjectInvitation::class, ['project_id' => $buddy->id, 'invited_by' => $this->p('kareem.fouad')->id, 'invitee_id' => ($this->people[$who] ?? null)?->id, 'identifier' => $who.'@'.self::DOMAIN,
                    'status' => $status, 'expires_at' => CarbonImmutable::parse($sent.' 09:00')->addDays(ProjectInvitation::LIFETIME_DAYS), 'responded_at' => $answered ? $answered.' 09:00' : null], $sent.' 09:00');
            }
            foreach ([
                ['nourhan.essam', 'I can help with the interface. I designed two apps for the IT club.', 'pending', '2026-10-12'], ['mazen.elgohary', 'I’d like to build the sign-up form.', 'approved', '2026-09-28'],
                ['ismail.badr', null, 'rejected', '2026-10-02'],
            ] as [$who, $message, $status, $day]) {
                $this->add(JoinRequest::class, ['project_id' => $buddy->id, 'user_id' => $this->p($who)->id, 'message' => $message, 'status' => $status, 'decided_at' => $status === 'pending' ? null : $day.' 20:00'], $day.' 14:00');
            }
            $this->add(ProjectMessage::class, ['project_id' => $buddy->id, 'team_id' => $team->id, 'user_id' => $this->p('mazen.elgohary')->id, 'body' => '@Kareem the form is ready for review.', 'broadcast' => false], '2026-10-12 21:00');
            $this->audit('kareem.fouad', 'project.member_removed', $buddy, '2026-10-06 12:00', ['project_id' => $buddy->id, 'text' => 'removed Salma Reda from the project']);
        }

        // Ten members, the most allowed, and one more person asking to join.
        $robotics = $this->independent('robotics-club', 'Robotics Club Website', 'seif.nabil', 'News, events and a parts library for the robotics club.',
            ['hazem.barakat', 'sherine.lamei', 'peter.naguib', 'toka.ramadan', 'maya.fahim', 'zeyad.moussa', 'fady.girgis', 'reem.osman', 'amr.hegazy'], '2026-09-18 10:00', 'QAR-9T2C');
        if ($robotics) {
            $this->tasks($robotics->teams()->first(), 'seif.nabil', [['Design the home page', 'seif.nabil', 'in_progress', 'high', '2026-10-16 17:00', []], ['List every part in the store room', 'peter.naguib', 'to_do', 'medium', '2026-10-10 17:00', []]]);
            $this->add(JoinRequest::class, ['project_id' => $robotics->id, 'user_id' => $this->p('ali.mahrous')->id, 'message' => 'I can look after the events page.', 'status' => 'pending'], '2026-10-12 15:00');
        }

        $this->independent('meal-planner', 'Weekly Meal Planner', 'sandra.milad', 'Plan a week of cheap meals and print the shopping list.', [], '2026-10-11 10:00', 'QAW-3K8P'); // one member, no tasks yet
        $this->independent('poetry-archive', 'Arabic Poetry Archive', 'nourhan.essam', 'A searchable collection of classical poems.', [], '2026-06-01 10:00', 'QAP-6H5D', ['status' => 'archived', 'archived_at' => '2026-08-30 10:00']);
    }

    // ── The Admin's records ───────────────────────────────────────────────────────────────────────────────────────

    private function adminRecords(): void
    {
        $admin = $this->p('nadia.kamal');
        if (Announcement::where('created_by', $admin->id)->exists()) {
            return;
        }

        $active = collect($this->people)->filter(fn (User $user) => $user->status === 'active' && ! $user->deleted_at);
        foreach ([
            ['Exam week opening hours', 'The library and the labs stay open until midnight during exam week.', ['Students', 'TAs'], ['In-app'], 'sent', 2],
            ['Grades are due on Thursday', 'Please release every final grade by Thursday at 5 PM.', ['Professors'], ['In-app', 'Email'], 'failed', 5],
            ['Planned maintenance', 'Milestone will be down for an hour on Friday at 6 AM.', ['Students', 'Professors', 'TAs', 'Admins'], ['In-app'], 'scheduled', -14],
        ] as [$title, $message, $audiences, $channels, $status, $days]) {
            $at = now()->subDays(max($days, 0));
            $announcement = $this->add(Announcement::class, ['created_by' => $admin->id, 'title' => $title, 'message' => $message, 'audiences' => $audiences, 'channels' => $channels, 'status' => $status,
                'scheduled_for' => $status === 'scheduled' ? now()->addDays(-$days) : null, 'sent_at' => $status === 'sent' ? $at : null,
                'failure_reason' => $status === 'failed' ? 'The mail server didn’t answer.' : null, 'attempts' => $status === 'failed' ? 3 : 0], $at);
            $roles = array_map(fn ($audience) => rtrim($audience, 's'), $audiences);
            foreach ($active->filter(fn (User $user) => in_array($user->role, $roles, true)) as $key => $user) {
                foreach ($channels as $channel) {
                    $state = $status === 'scheduled' ? 'pending' : ($channel === 'Email' ? 'failed' : 'sent');
                    $announcement->deliveries()->create(['recipient_id' => $user->id, 'channel' => $channel === 'Email' ? 'email' : 'in_app', 'status' => $state, 'attempts' => $state === 'failed' ? 3 : 0,
                        'last_error' => $state === 'failed' ? 'The mail server didn’t answer.' : null, 'delivered_at' => $state === 'sent' ? $at : null,
                        'read_at' => $state === 'sent' && in_array($key, ['malak.sherif', 'khaled.zaki'], true) ? $at->copy()->addHour() : null]);
                }
            }
        }

        // One import that went through, with a conflict still to decide, one that is only previewed, and one that failed.
        $import = fn (string $type, string $name, string $status, array $counts, string $at) => $this->add(CsvImport::class, ['uploaded_by' => $admin->id, 'type' => $type, 'original_name' => $name,
            'stored_path' => 'imports/'.$name, 'status' => $status, 'processed_count' => array_sum($counts), 'accepted_count' => $counts[0], 'skipped_count' => $counts[1], 'rejected_count' => $counts[2],
            'conflict_count' => $counts[3], 'confirmed_at' => $status === 'confirmed' ? $at : null], $at);
        $row = fn (string $id, string $name, string $email, string $course = 'SWE 310') => ['student_id' => $id, 'full_name' => $name, 'email' => $email, 'course_code' => $course, 'semester' => 'Fall 2026'];
        $confirmed = $import('students', 'qa-demo-fall-roster.csv', 'confirmed', [1, 1, 2, 1], '2026-09-01 10:00');
        $maya = $this->p('maya.fahim');
        foreach ([
            ['accepted', 'All required values are valid.', $row($maya->student_id ?? 'QA-230015', $maya->name, $maya->email), 'approved'],
            ['skipped', 'Identical duplicate row in this file.', $row($maya->student_id ?? 'QA-230015', $maya->name, $maya->email), null],
            ['rejected', 'Invalid email address.', $row('QA-239001', 'Omar Fathy', 'omar.fathy@'), null],
            ['rejected', 'Course code is not offered in the selected semester.', $row('QA-239002', 'Nesma Lotfy', 'nesma.lotfy@'.self::DOMAIN, 'GP 401'), null],
            ['conflict', 'An existing account uses this email or student ID; no data will be overwritten.', $row('QA-239003', 'Zeyad M. Moussa', 'zeyad.moussa@'.self::DOMAIN), null],
        ] as $index => [$result, $reason, $payload, $resolution]) {
            $confirmed->rows()->create(['row_number' => $index + 2, 'result' => $result, 'reason' => $reason, 'payload' => $payload, 'resolution' => $resolution,
                'resolved_by' => $resolution ? $admin->id : null, 'resolved_at' => $resolution ? '2026-09-01 10:05' : null]);
        }
        $import('staff', 'qa-demo-new-staff.csv', 'previewed', [2, 0, 1, 0], '2026-10-12 10:00');
        $import('students', 'qa-demo-wrong-format.csv', 'failed', [0, 0, 0, 0], '2026-10-10 10:00');

        foreach ([
            ['malak.sherif', 'name', 'Malak Sherif', 'Malak Sherif Ahmed', 'My full name is on my national ID.', 'open'],
            ['peter.naguib', 'student_id', 'QA-230032', 'QA-230023', 'Two digits were swapped.', 'approved'],
            ['ali.mahrous', 'email', 'ali.mahrous@'.self::DOMAIN, 'ali@'.self::DOMAIN, null, 'rejected'],
        ] as [$who, $field, $current, $wanted, $message, $status]) {
            $this->add(DataRequest::class, ['user_id' => $this->p($who)->id, 'field' => $field, 'current_value' => $current, 'requested_value' => $wanted, 'message' => $message, 'status' => $status,
                'decided_by' => $status === 'open' ? null : $admin->id, 'decided_at' => $status === 'open' ? null : '2026-10-05 12:00'], '2026-10-04 12:00');
        }

        foreach ([
            ['MS-QA01', 'yara.helmy', 'cant_sign_in', 'I never got the email that confirms my address, so I can’t sign in.', 'open'],
            ['MS-QA02', 'ismail.badr', 'team_membership', 'Team formation closed while I was ill and I still have no team.', 'in_progress'],
            ['MS-QA03', 'mazen.elgohary', 'submission_upload', 'My presentation is 31 MB and the page says the limit is 25 MB.', 'resolved'],
            ['MS-QA04', 'reem.osman', 'grades_feedback', 'My grade is higher than my team’s and I want to check that it’s correct.', 'resolved'],
            ['MS-QA05', null, 'other', 'I’m a parent. Can I see my daughter’s project deadlines?', 'open'],
        ] as [$reference, $who, $category, $text, $status]) {
            $person = $who ? $this->p($who) : null;
            $this->add(ProblemReport::class, ['reference' => $reference, 'user_id' => $person?->id, 'name' => $person->name ?? 'Visitor', 'email' => $person->email ?? 'visitor@'.self::DOMAIN,
                'category' => $category, 'description' => $text, 'status' => $status], '2026-10-11 12:00');
        }

        $energy = Project::where('submission_key', self::KEY.'energy-monitor')->first();
        if ($energy) {
            foreach ([['Resolve account issue', 'Ismail says he has no team. Checking the team list.', '2026-10-12 11:00', '2026-10-12 11:12'], ['Investigate reported content', 'A student reported a message in the project chat.', '2026-10-08 09:00', null]] as [$reason, $details, $at, $ended]) {
                $this->add(SupportSession::class, ['project_id' => $energy->id, 'admin_id' => $admin->id, 'reason' => $reason, 'details' => $details,
                    'expires_at' => CarbonImmutable::parse($at)->addMinutes(SupportSession::MINUTES), 'ended_at' => $ended], $at);
            }
            $this->audit('nadia.kamal', 'project.support_opened', $energy, '2026-10-12 11:00', ['reason' => 'Resolve account issue']);
        }
        $this->audit('nadia.kamal', 'user.deactivated', $this->p('bassel.hamdy'), '2026-04-05 10:00', []);
        $this->audit('nadia.kamal', 'course.ta_removed', $this->courses['DBS 220'], '2026-09-20 10:00', ['ta_id' => $this->p('heba.tawfik')->id]);
    }

    // ── Materials, reminders and notifications ────────────────────────────────────────────────────────────────────

    private function personalRecords(): void
    {
        foreach ([
            ['SWE 310', 'layla.mansour', 'How to write a domain model', 'domain-model-guide.txt', "Start with the words the users say.\nEach concept gets one name.\nDraw a line only where one concept needs another.\n", true],
            ['GP 401', 'layla.mansour', 'Notes for the jury (not shared with the assistant)', 'jury-notes.txt', "Every team presents for 15 minutes and answers questions for 10.\n", false],
        ] as [$code, $who, $title, $file, $text, $approved]) {
            if (! AssistantSource::where('course_id', $this->courses[$code]->id)->where('title', $title)->exists()) {
                $by = $this->p($who)->id;
                $this->add(AssistantSource::class, ['kind' => 'material', 'course_id' => $this->courses[$code]->id, 'title' => $title, 'file_name' => $file, 'mime' => 'text/plain', 'size' => strlen($text), 'content' => $text,
                    'revision' => hash('sha256', $text), 'uploaded_by' => $by, 'approved_by' => $approved ? $by : null, 'approved_at' => $approved ? '2026-09-10 10:00' : null, 'state' => 'pending'], '2026-09-10 10:00');
            }
        }

        foreach ([
            ['mazen.elgohary', 'Practise the M2 presentation', '2026-10-17 18:00', null], ['mazen.elgohary', 'Call the sensor supplier', '2026-10-09 10:00', '2026-10-09 10:00'],
            ['layla.mansour', 'Book the jury room for May', '2026-10-28 09:00', null], ['youssef.gamal', 'Print the review sheets', '2026-10-15 08:00', null],
        ] as [$who, $title, $at, $sent]) {
            $owner = $this->p($who)->id;
            if (! PersonalReminder::where('user_id', $owner)->where('title', $title)->exists()) {
                $this->add(PersonalReminder::class, ['user_id' => $owner, 'title' => $title, 'remind_at' => $at, 'sent_at' => $sent], '2026-10-08 10:00');
            }
        }

        $energy = Project::where('submission_key', self::KEY.'energy-monitor')->value('id');
        $team = $energy ? route('student.team.show', $energy, false) : null;
        $milestones = $energy ? route('student.milestones.index', $energy, false) : null;
        // who, category, message, page, hours ago, read
        foreach ([
            ['mazen.elgohary', 'feedback', 'Review posted for Requirements and Architecture: Needs resubmission.', $milestones, 3, false],
            ['mazen.elgohary', 'deadlines', 'Requirements and Architecture is due in 7 days.', $milestones, 20, false],
            ['mazen.elgohary', 'team_requests', 'Farah Shawky wants to team up on Clinic Appointments Database.', null, 26, false],
            ['mazen.elgohary', 'tasks', 'Dr. Layla Mansour assigned you “Prepare the architecture slides” on Smart Campus Energy Monitor.', null, 50, true],
            ['mazen.elgohary', 'announcements', 'Broadcast from Dr. Layla Mansour (Smart Campus Energy Monitor): M2 closes on October 20 at 5 PM for every team.', null, 72, true],
            ['malak.sherif', 'feedback', 'Dr. Layla Mansour asked for changes on “Draw the alert service”.', null, 4, false],
            ['malak.sherif', 'tasks', 'Mazen El Gohary assigned you “Proofread the slides” on Smart Campus Energy Monitor.', null, 30, true],
            ['tamer.younis', 'team_requests', 'Dr. Layla Mansour approved your request to leave Power Pulse on Smart Campus Energy Monitor.', null, 200, true],
            ['amr.hegazy', 'deadlines', 'Deadline extended for Project Proposal to Oct 16, 2026 17:00.', $milestones, 48, false],
            ['farah.shawky', 'team_requests', 'Kareem Fouad invited you to join Study Buddy Matcher. The invitation expires in 7 days.', route('projects.join', 'QAS-4M7B', false), 40, false],
            ['layla.mansour', 'team_requests', 'Adam Rizk asked to leave Grid Watchers on Smart Campus Energy Monitor.', route('professor.teams.index', absolute: false), 16, false],
            ['layla.mansour', 'tasks', 'Amr Hegazy (Watt Wise, Smart Campus Energy Monitor) reported a blocker: Only two of us are left.', null, 45, false],
            ['layla.mansour', 'feedback', 'Youssef Gamal reviewed Requirements and Architecture for Solar Sense.', null, 60, true],
            ['youssef.gamal', 'tasks', 'Malak Sherif mentioned you on “Draw the alert service”.', null, 22, false],
            ['nadia.kamal', 'announcements', 'Malak Sherif asked you to correct their full name.', route('admin.users', absolute: false), 10, false],
        ] as [$who, $category, $message, $url, $hours, $read]) {
            $user = $this->p($who);
            // The same person and message always give the same id, so a second run finds it.
            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, $user->email.$message)->toString();
            if (DB::table('notifications')->where('id', $id)->exists()) {
                continue;
            }
            $at = now()->subHours($hours);
            DB::table('notifications')->insert(['id' => $id, 'type' => AcademicUpdate::class, 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
                'data' => json_encode(['message' => $message, 'url' => $url ?? route('notifications', absolute: false), 'category' => $category], JSON_UNESCAPED_UNICODE),
                'read_at' => $read ? $at->copy()->addHour() : null, 'created_at' => $at, 'updated_at' => $at]);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Create one record with the time it happened. Task updates and reviews show these dates.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function add(string $class, array $values, mixed $at): Model
    {
        $model = (new $class)->forceFill($values);
        $model->forceFill(['created_at' => $at]);
        if ($class::UPDATED_AT !== null) {
            $model->forceFill(['updated_at' => $at]);
        }
        $model->save();

        return $model;
    }

    /** @return list<int> */
    private function ids(array $keys): array
    {
        return array_map(fn (string $key) => $this->p($key)->id, $keys);
    }

    /** A new academic project, or null when an earlier run already made it: then everything in it stays as it is. */
    private function project(string $key, string $title, string $course, string $professor, array $details, array $milestones, array $criteria, string $at): ?Project
    {
        if (Project::withTrashed()->where('submission_key', self::KEY.$key)->exists()) {
            return null;
        }
        $status = $details['status'] ?? 'active';
        $record = $this->courses[$course];
        $formation = $details['formation_deadline'] ?? null;
        $locked = $formation && $formation < config('demo.clock') ? ['teams_locked_for' => $formation] : [];
        $project = $this->add(Project::class, [
            'type' => 'academic', 'title' => $title, 'course_id' => $record->id, 'professor_id' => $this->p($professor)->id, 'submission_key' => self::KEY.$key, 'status' => $status,
            'published_at' => $status === 'draft' ? null : $at,
            'settings' => ['semester' => $record->semester, 'color' => 'Royal blue', 'formation' => 'Students choose', 'late_policy' => 'Block after deadline', 'resubmit' => true, 'reminders' => true, 'ta_permission' => 'Full review', ...$locked],
            ...$details,
        ], $at);
        foreach ($milestones as $position => [$name, $due, $types, $weight, $description]) {
            Milestone::create(['project_id' => $project->id, 'name' => $name, 'description' => $description, 'due_at' => $due.' 17:00', 'deliverable_types' => $types, 'weight' => $weight,
                'points' => (int) round($details['total_grade'] * $weight / 100), 'position' => $position]);
        }
        foreach ($criteria as $position => [$name, $points]) {
            $project->criteria()->create(['name' => $name, 'max_points' => $points, 'position' => $position]);
        }
        if ($status !== 'draft') {
            $this->audit($professor, 'project.published', $project, $at, ['title' => $title]);
        }

        return $project;
    }

    private function independent(string $key, string $title, string $owner, string $description, array $members, string $at, string $code, array $more = []): ?Project
    {
        if (Project::withTrashed()->where('submission_key', self::KEY.$key)->exists()) {
            return null;
        }
        $project = $this->add(Project::class, ['type' => 'independent', 'title' => $title, 'description' => $description, 'owner_id' => $this->p($owner)->id, 'submission_key' => self::KEY.$key,
            'join_code' => $code, 'status' => 'active', 'published_at' => $at, ...$more], $at);
        $this->team($project, 'Project team', [$owner, ...$members], $at);

        return $project;
    }

    private function participants(Project $project, array $keys): void
    {
        $project->participants()->attach(array_fill_keys($this->ids($keys), ['permission' => 'student']));
    }

    private function assistant(Project $project, string $key, string $permission): void
    {
        $project->participants()->attach($this->p($key)->id, ['permission' => $permission === 'full_review' ? 'review' : 'comment']);
        ProjectTaPermission::create(['project_id' => $project->id, 'ta_id' => $this->p($key)->id, 'permission' => $permission, 'assigned_by' => $project->professor_id]);
    }

    /** @param  list<string>  $keys  the first one leads, unless the team has no leader */
    private function team(Project $project, string $name, array $keys, string $at, bool $leader = true): Team
    {
        $team = $this->add(Team::class, ['project_id' => $project->id, 'name' => $name, 'leader_id' => $leader ? $this->p($keys[0])->id : null, 'leader_assigned_by' => $leader ? $project->professor_id : null], $at);
        $team->members()->attach(array_fill_keys($this->ids($keys), ['created_at' => $at, 'updated_at' => $at]));

        return $team;
    }

    /**
     * A submission with its versions and reviews.
     *
     * @param  list<array{0: string, 1: string, 2: list<array{0: string, 1: string}>}>  $versions  who, when, files
     * @param  list<array<int, mixed>>  $reviews  version, reviewer, action, when, feedback, grade, scores, adjustments
     */
    private function submission(Team $team, Milestone $milestone, string $status, array $versions, array $reviews = []): void
    {
        $final = collect($reviews)->firstWhere(2, 'finalize');
        $submission = $this->add(Submission::class, ['team_id' => $team->id, 'milestone_id' => $milestone->id, 'status' => $status, 'revision' => count($versions) + count($reviews),
            'grade' => $final[5] ?? null, 'finalized_at' => $final[3] ?? null], $versions[0][1]);
        $saved = [];
        foreach ($versions as $index => [$who, $at, $files]) {
            $version = $saved[] = $submission->versions()->make(['number' => $index + 1, 'submitter_id' => $this->p($who)->id, 'links' => []]);
            $version->forceFill(['created_at' => $at])->save();
            foreach ($files as [$label, $name]) {
                Attachment::forceCreate(['submission_version_id' => $version->id, 'project_id' => $team->project_id, 'uploader_id' => $this->p($who)->id, 'label' => $label, ...$this->file($name), 'created_at' => $at]);
            }
        }
        foreach ($reviews as $review) {
            [$index, $who, $action, $at, $feedback] = $review;
            $this->add(SubmissionReview::class, ['submission_id' => $submission->id, 'submission_version_id' => $saved[$index]->id, 'reviewer_id' => $this->p($who)->id, 'action' => $action, 'feedback' => $feedback,
                'grade' => $review[5] ?? null, 'scores' => $review[6] ?? [], 'adjustments' => $review[7] ?? []], $at);
        }
    }

    /** @return array{name: string, mime: string, size: int, sha256: string, content: string} a small file that really opens */
    private function file(string $name): array
    {
        [$mime, $content] = str_ends_with($name, '.csv')
            ? ['text/csv', "supplier,price,delivery\nNile Sensors,450,3 days\nDelta Controls,390,10 days\n"]
            : ['application/pdf', PdfTable::make(Str::headline(pathinfo($name, PATHINFO_FILENAME)), 'Sample file for the Milestone demo', ['Section', 'Content'],
                [['Summary', 'A short sample that stands in for the team’s real document.'], ['Status', 'Demo data only.']])];

        return ['name' => $name, 'mime' => $mime, 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'content' => $content];
    }

    /**
     * Tasks with the moves that took them to their column.
     *
     * @param  list<array{0: string, 1: string|null, 2: string, 3: string, 4: string, 5: array<string, mixed>}>  $rows  title, assignee, status, priority, due, more
     * @return array<string, Task>
     */
    private function tasks(Team $team, string $creator, array $rows): array
    {
        $by = $this->p($creator)->id;
        $clock = config('demo.clock');
        $tasks = [];
        foreach ($rows as [$title, $assignee, $status, $priority, $due, $more]) {
            $created = CarbonImmutable::parse($due)->subDays(12);
            $task = $tasks[$title] = $this->add(Task::class, ['team_id' => $team->id, 'assignee_id' => $assignee ? $this->p($assignee)->id : null, 'created_by' => $by, 'title' => $title, 'status' => $status,
                'priority' => $priority, 'due_at' => $due, 'official' => ! $team->project->isIndependent(), 'completed_at' => $status === 'done' ? CarbonImmutable::parse($due)->subHours(3) : null,
                // Already reported as overdue, so seeding never sends messages later.
                'overdue_notified_at' => $status !== 'done' && $due < $clock ? CarbonImmutable::parse($due)->addHour() : null, ...$more], $created);
            $steps = array_slice(['to_do', 'in_progress', 'in_review', 'done'], 0, array_search($status, ['to_do', 'in_progress', 'in_review', 'done'], true) + 1);
            foreach ($steps as $index => $to) {
                TaskStatusChange::create(['task_id' => $task->id, 'user_id' => $index === 0 || $to === 'done' ? $by : $task->assignee_id, 'from' => $steps[$index - 1] ?? null, 'to' => $to,
                    'note' => $index === 0 ? 'Created' : null, 'created_at' => $created->addDays(3 * $index)]);
            }
        }

        return $tasks;
    }

    private function comment(Task $task, string $who, string $body, string $at): void
    {
        $task->comments()->create(['user_id' => $this->p($who)->id, 'body' => $body, 'created_at' => $at, 'updated_at' => $at]);
    }

    /** Activity feeds and the Admin's audit log. Every entry says it belongs to this dataset. */
    private function audit(string $who, string $action, Model $subject, string $at, array $details): void
    {
        AuditLog::forceCreate(['actor_id' => $this->p($who)->id, 'action' => $action, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'details' => [...$details, 'dataset' => 'discussion-demo'], 'created_at' => $at]);
    }
}
