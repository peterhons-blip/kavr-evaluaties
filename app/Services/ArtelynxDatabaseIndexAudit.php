<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ArtelynxDatabaseIndexAudit
{
    // Candidate left-prefixes derived from current application queries.
    // These are inspection hints, not instructions to execute DDL.
    private const CANDIDATES = [
        'students' => [['school_id','dko3_stamnummer'],['school_id','is_active','deleted_at']],
        'school_user' => [['user_id','school_id'],['school_id','is_active']],
        'school_roles' => [['school_id','slug']],
        'school_user_permissions' => [['school_id','user_id','permission']],
        'core_competencies' => [['school_id','code']],
        'learning_goals' => [['school_id','core_competency_id','is_active'],['school_id','grade_code','core_competency_id']],
        'education_subjects' => [['school_id','education_domain_id']],
        'education_programs' => [['school_id','education_domain_id']],
        'education_grade_years' => [['school_id','education_program_id']],
        'student_school_years' => [['school_id','student_id']],
        'student_subject_assignments' => [['student_subject_enrollment_id','teacher_user_id'],['school_location_id']],
        'access_audit_events' => [['school_id','created_at']],
    ];

    public function inspect(): array
    {
        $columns = DB::select('SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()');
        $indexes = DB::select('SELECT TABLE_NAME AS table_name, INDEX_NAME AS index_name, COLUMN_NAME AS column_name, SEQ_IN_INDEX AS position, SUB_PART AS sub_part, NON_UNIQUE AS non_unique, INDEX_TYPE AS index_type FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');
        $tables = [];
        foreach ($columns as $column) $tables[$column->table_name][$column->column_name] = true;
        $existing = [];
        foreach ($indexes as $index) {
            $entry = &$existing[$index->table_name][$index->index_name];
            $entry['columns'][] = $index->column_name;
            $entry['parts'][] = $index->column_name.($index->sub_part === null ? '' : ' ('.$index->sub_part.')');
            $entry['type'] = $index->index_type;
            $entry['full'] = ($entry['full'] ?? true) && $index->sub_part === null && strtoupper($index->index_type) === 'BTREE';
            $entry['unique'] = !(bool)$index->non_unique;
            unset($entry);
        }
        $result = [];
        foreach (self::CANDIDATES as $table => $candidates) {
            foreach ($candidates as $candidate) {
                if (array_diff($candidate, array_keys($tables[$table] ?? []))) {
                    $result[] = ['table'=>$table,'columns'=>$candidate,'status'=>'unavailable','index'=>null];
                    continue;
                }
                $match = null;
                foreach ($existing[$table] ?? [] as $name => $index) {
                    if ($index['full'] && array_slice($index['columns'], 0, count($candidate)) === $candidate) {
                        $match = $name;
                        break;
                    }
                }
                $result[] = ['table'=>$table,'columns'=>$candidate,'status'=>$match === null ? 'review' : 'covered','index'=>$match];
            }
        }
        $inventory = [];
        foreach ($existing as $table => $items) {
            foreach ($items as $name => $index) $inventory[] = ['table'=>$table,'name'=>$name,'columns'=>$index['parts'],'unique'=>$index['unique'],'type'=>$index['type']];
        }
        return ['candidates'=>$result,'inventory'=>$inventory];
    }
}
