<?php
declare(strict_types=1);

// Application roles
const ROLE_ADMIN    = 'admin';
const ROLE_LECTURER = 'lecturer';
const ROLE_STUDENT  = 'student';

const ALL_ROLES = [ROLE_ADMIN, ROLE_LECTURER, ROLE_STUDENT];

// User account statuses
const USER_PENDING   = 'pending_activation';
const USER_ACTIVE    = 'active';
const USER_SUSPENDED = 'suspended';

// Student levels
const LEVEL_ND1 = 'ND1';
const LEVEL_ND2 = 'ND2';
const ALL_LEVELS = [LEVEL_ND1, LEVEL_ND2];

// Identifier categories
const ID_CATEGORY_LECTURER = 'lecturer';
const ID_CATEGORY_ND1      = 'nd1';
const ID_CATEGORY_ND2      = 'nd2';
const ALL_ID_CATEGORIES    = [ID_CATEGORY_LECTURER, ID_CATEGORY_ND1, ID_CATEGORY_ND2];

// Semesters
const ALL_SEMESTERS = ['First', 'Second'];

// Assignment statuses
const ASSIGNMENT_DRAFT     = 'draft';
const ASSIGNMENT_SCHEDULED = 'scheduled';
const ASSIGNMENT_OPEN      = 'open';
const ASSIGNMENT_CLOSED    = 'closed';

// Question types
const QUESTION_TYPES = [
    'mcq'          => 'Multiple Choice',
    'true_false'   => 'True / False',
    'fill_blank'   => 'Fill in the Blank',
    'short_answer' => 'Short Answer',
    'essay'        => 'Essay / Descriptive',
    'file_upload'  => 'Document Upload',
];

const AUTO_GRADABLE_TYPES = ['mcq', 'true_false', 'fill_blank', 'short_answer'];

// Submission statuses (SRS Section 11.4)
const SUB_DRAFT              = 'draft';
const SUB_AWAITING_GRADING   = 'awaiting_grading';
const SUB_GRADING_PROGRESS   = 'grading_in_progress';
const SUB_AWAITING_APPROVAL  = 'awaiting_approval';
const SUB_RESULTS_PUBLISHED  = 'results_published';

const SUBMISSION_STATUS_LABELS = [
    SUB_DRAFT             => 'Draft (Not Submitted)',
    SUB_AWAITING_GRADING  => 'Awaiting Grading',
    SUB_GRADING_PROGRESS  => 'Grading in Progress',
    SUB_AWAITING_APPROVAL => 'Awaiting Lecturer Approval',
    SUB_RESULTS_PUBLISHED => 'Results Published',
];

// Question grade statuses (SRS Section 11.4)
const GRADE_PENDING         = 'pending';
const GRADE_REQUIRES_REVIEW = 'requires_review';
const GRADE_GRADED          = 'graded';
const GRADE_APPROVED        = 'approved';

const GRADE_STATUS_LABELS = [
    GRADE_PENDING         => 'Pending',
    GRADE_REQUIRES_REVIEW => 'Requires Review',
    GRADE_GRADED          => 'Graded',
    GRADE_APPROVED        => 'Approved',
];

// Upload storage directories relative to project root
const UPLOAD_SUBDIRS = [
    'assignment_attachments' => 'uploads/assignment-attachments',
    'submissions'            => 'uploads/submissions',
    'imports'                => 'uploads/imports',
    'branding'               => 'uploads/branding',
];

// Continuous Assessment (CA) gradebook
const CA_TOTAL_MARKS = 40.0;
const CA_COMPONENT_ASSIGNMENTS = 'assignments';
const CA_COMPONENT_MANUAL = 'manual';
const CA_GRADE_LEGEND = [
    'A' => '70 – 100',
    'B' => '60 – 69',
    'C' => '50 – 59',
    'D' => '45 – 49',
    'E' => '40 – 44',
    'F' => '0 – 39',
];

// Default security parameters
const PASSWORD_MIN_LENGTH    = 8;
const TOKEN_ACTIVATION_HOURS = 72;
const TOKEN_RESET_HOURS      = 2;
const DEFAULT_PAGE_SIZE      = 15;
