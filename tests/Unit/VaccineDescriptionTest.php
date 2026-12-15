<?php

namespace Tests\Unit;

use App\Support\VaccineDescription;
use PHPUnit\Framework\TestCase;

class VaccineDescriptionTest extends TestCase
{
    public function test_it_splits_a_structured_description_into_clinical_metadata(): void
    {
        $parts = VaccineDescription::parse("Bacillus Calmette-Guérin (BCG):\n\nTarget Disease: Tuberculosis\nTotal Doses: 1 dose\n\n"
            ."Recommended Age: At birth or earliest contact after birth\n\nMinimum Age: 0 days (Birth)\n\n"
            ."Minimum Inter-Dose Interval: Not applicable\n\nOverdue Threshold: 28 days post-birth if unadministered", 'BCG');

        $this->assertSame('Bacillus Calmette-Guérin', $parts['clinical_name']);
        $this->assertSame('Tuberculosis', $parts['target']);
        $this->assertSame('1 Dose', $parts['doses']);
        $this->assertSame('28 days post-birth if unadministered', $parts['overdue']);
        $this->assertSame(['Recommended Age', 'Minimum Age', 'Minimum Inter-Dose Interval'], array_column($parts['details'], 'label'));
        $this->assertNull($parts['prose']);
    }

    public function test_it_reads_plural_targets_and_labelled_doses(): void
    {
        $parts = VaccineDescription::parse("Measles, Mumps, Rubella Vaccine (MMR):\n\nTarget Diseases: Measles, Mumps, Rubella\n\nTotal Doses: 2 doses\n\n"
            ."Dose 1 (MCR1): Minimum age of 9 months (270 days / 36 weeks)\n\nDose 2 (MCR2): Minimum age of 12 months (365 days / 52 weeks); minimum interval of 12 weeks (84 days) after Dose 1\n\n"
            .'Overdue Threshold: 30 days after due date', 'MMR');

        $this->assertSame('Measles, Mumps, Rubella Vaccine', $parts['clinical_name']);
        $this->assertSame('Measles, Mumps, Rubella', $parts['target']);
        $this->assertSame('2 Doses', $parts['doses']);
        $this->assertSame(['Dose 1 (MCR1)', 'Dose 2 (MCR2)'], array_column($parts['details'], 'label'));
    }

    public function test_it_keeps_a_parenthetical_that_is_not_the_vaccine_code(): void
    {
        $parts = VaccineDescription::parse("Hepatitis B Vaccine (HepB Birth Dose):\nTarget Disease: Hepatitis B virus infection", 'Hepatitis B');

        $this->assertSame('Hepatitis B Vaccine (HepB Birth Dose)', $parts['clinical_name']);
    }

    public function test_free_text_falls_back_to_prose(): void
    {
        $parts = VaccineDescription::parse("Seasonal influenza vaccine for the yearly campaign.\nGiven every year.", 'Flu');

        $this->assertNull($parts['target']);
        $this->assertSame([], $parts['details']);
        $this->assertSame("Seasonal influenza vaccine for the yearly campaign.\nGiven every year.", $parts['prose']);
        $this->assertSame([], VaccineDescription::parse(null, 'X')['details']);
    }
}
