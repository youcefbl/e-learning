<?php

namespace Database\Seeders;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Demo courses: published, in review and draft, in Arabic and French. */
class CourseDemoSeeder extends Seeder
{
    public function run(): void
    {
        $karim = User::query()->where('email', 'teacher@demo.test')->firstOrFail();
        $sarah = User::query()->where('email', 'teacher2@demo.test')->firstOrFail();

        $courses = [
            [$karim, 'ar', 'beginner', CourseStatus::Published,
                ['ar' => 'الرياضيات للسنة الرابعة متوسط', 'fr' => 'Mathématiques 4e année moyenne', 'en' => 'Mathematics, 4th year middle school'],
                ['ar' => 'مراجعة كاملة لبرنامج الرياضيات استعدادًا لشهادة التعليم المتوسط.', 'fr' => 'Révision complète du programme pour le BEM.'],
                ['ar' => ['حل المعادلات من الدرجة الأولى', 'فهم الدوال الخطية', 'حساب المساحات والحجوم', 'التدرب على مواضيع BEM']],
                [['الأعداد والحساب', ['الأعداد الناطقة', 'القوى', 'الجذور التربيعية']], ['الدوال', ['الدالة الخطية', 'الدالة التآلفية']], ['الهندسة', ['مبرهنة فيثاغورس', 'مبرهنة طالس', 'الحجوم']]]],
            [$karim, 'ar', 'intermediate', CourseStatus::Published,
                ['ar' => 'الفيزياء: الكهرباء والمغناطيسية', 'fr' => 'Physique : électricité et magnétisme'],
                ['ar' => 'دروس وتمارين محلولة في الكهرباء لطلاب الثانوي.'],
                ['ar' => ['قانون أوم', 'الدارات الكهربائية', 'الحقل المغناطيسي']],
                [['الدارات الكهربائية', ['التيار والتوتر', 'قانون أوم', 'تمارين محلولة']], ['المغناطيسية', ['الحقل المغناطيسي', 'التحريض الكهرومغناطيسي']]]],
            [$sarah, 'fr', 'beginner', CourseStatus::Published,
                ['fr' => 'Français : expression écrite', 'ar' => 'الفرنسية: التعبير الكتابي', 'en' => 'French: written expression'],
                ['fr' => 'Rédiger des textes clairs : lettre, résumé, argumentation.'],
                ['fr' => ['Structurer un paragraphe', 'Rédiger une lettre formelle', 'Argumenter avec des connecteurs']],
                [['Les bases', ['Le paragraphe', 'Les connecteurs logiques']], ['Types de textes', ['La lettre', 'Le résumé', "L'argumentation"]]]],
            [$sarah, 'fr', 'advanced', CourseStatus::Published,
                ['fr' => 'Préparation au baccalauréat : philosophie', 'ar' => 'التحضير للبكالوريا: الفلسفة'],
                ['fr' => 'Méthode de la dissertation et grandes notions du programme.'],
                ['fr' => ['Construire une problématique', 'Rédiger une dissertation', 'Maîtriser les notions clés']],
                [['Méthode', ['La problématique', 'Le plan dialectique']], ['Notions', ['La conscience', 'La liberté', 'La vérité']]]],
            [$karim, 'en', 'all', CourseStatus::Published,
                ['en' => 'English for everyday conversation', 'ar' => 'الإنجليزية للمحادثة اليومية', 'fr' => 'Anglais pour la conversation'],
                ['en' => 'Speak with confidence in daily situations.', 'ar' => 'تحدّث بثقة في مواقف الحياة اليومية.'],
                ['en' => ['Introduce yourself', 'Ask for directions', 'Talk about your day']],
                [['Getting started', ['Greetings', 'Introducing yourself']], ['Out and about', ['Directions', 'Shopping', 'At the café']]]],
            [$sarah, 'fr', 'intermediate', CourseStatus::Review,
                ['fr' => 'Sciences naturelles : la cellule', 'ar' => 'العلوم الطبيعية: الخلية'],
                ['fr' => 'Structure et fonctions de la cellule.'],
                [],
                [['La cellule', ['Structure', 'Division cellulaire']]]],
            [$karim, 'ar', 'beginner', CourseStatus::Draft,
                ['ar' => 'مدخل إلى البرمجة بلغة بايثون'],
                ['ar' => 'أولى خطواتك في البرمجة.'],
                [],
                [['الأساسيات', ['المتغيرات', 'الشروط']]]],
        ];

        foreach ($courses as $i => [$teacher, $language, $level, $status, $title, $summary, $outcomes, $modules]) {
            $course = Course::query()->create([
                'title' => $title,
                'summary' => $summary,
                'description' => [$language => $summary[$language] ?? reset($summary)],
                'outcomes' => $outcomes,
                'level' => $level,
                'language' => $language,
                'status' => $status,
                'owner_id' => $teacher->id,
            ]);
            $course->forceFill([
                'published_at' => $status === CourseStatus::Published ? now()->subDays(30 - $i * 3) : null,
                'submitted_at' => $status === CourseStatus::Review ? now()->subDay() : null,
            ])->saveQuietly();
            $course->teachers()->attach($teacher->id);

            foreach ($modules as $mi => [$moduleTitle, $lessons]) {
                $module = $course->modules()->create(['title' => $moduleTitle, 'sort' => $mi]);
                foreach ($lessons as $li => $lessonTitle) {
                    $module->lessons()->create([
                        'course_id' => $course->id,
                        'title' => $lessonTitle,
                        'type' => 'text',
                        'body' => '<p>'.e($lessonTitle).'</p><p>'.e($summary[$language] ?? reset($summary)).'</p>',
                        'duration_seconds' => (8 + ($li * 4) + $mi * 3) * 60,
                        'is_preview' => $mi === 0 && $li === 0,
                        'sort' => $li,
                    ]);
                }
            }
        }
    }
}
