<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $defaultConnection = config('database.default');
        $payrollDatabase = config("database.connections.{$defaultConnection}.database");
        $applicantDatabase = config('database.connections.applicant.database');
        $applicantPrefix = config('database.connections.applicant.prefix');

        if (
            $payrollDatabase !== 'payroll_test'
            || $applicantDatabase !== 'payroll_test'
            || $applicantPrefix !== 'test_applicant_'
        ) {
            throw new LogicException(
                'Tests may only run against payroll_test and test_applicant_ tables.',
            );
        }

        return $app;
    }
}
