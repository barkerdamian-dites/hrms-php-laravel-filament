<?php

namespace Database\Seeders;

use App\Models\EmploymentStatus;
use App\Models\Ministry;
use App\Models\Position;
use Database\Seeders\Support\Demo;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        // The migration creates the Governor's Office; the demo only gives it an address.
        Ministry::governorOffice()->update([
            'address' => Demo::t('Governorate Building, 60m Street, Erbil', 'بینای پارێزگا، شەقامی ٦٠ مەتری، هەولێر', 'مبنى المحافظة، شارع ٦٠ متر، أربيل'),
        ]);

        $ministries = [
            [
                'name' => Demo::t('Ministry of Health', 'وەزارەتی تەندروستی', 'وزارة الصحة'),
                'address' => Demo::t('Salim Street, Sulaymaniyah', 'شەقامی سالم، سلێمانی', 'شارع سالم، السليمانية'),
            ],
            [
                'name' => Demo::t('Ministry of Education', 'وەزارەتی پەروەردە', 'وزارة التربية'),
                'address' => Demo::t('Nakhoshkhana Road, Duhok', 'ڕێگای نەخۆشخانە، دهۆک', 'طريق المستشفى، دهوك'),
            ],
            [
                'name' => Demo::t('Ministry of Finance', 'وەزارەتی دارایی', 'وزارة المالية'),
                'address' => Demo::t('Karrada, Baghdad', 'کەڕادە، بەغدا', 'الكرادة، بغداد'),
            ],
        ];

        foreach ($ministries as $ministry) {
            Ministry::create($ministry);
        }

        $departmentNames = [
            'Human Resources' => Demo::t('Human Resources', 'سەرچاوەی مرۆیی', 'الموارد البشرية'),
            'Finance & Accounting' => Demo::t('Finance & Accounting', 'دارایی و ژمێریاری', 'المالية والمحاسبة'),
            'Information Technology' => Demo::t('Information Technology', 'تەکنەلۆژیای زانیاری', 'تكنولوجيا المعلومات'),
            'Administration' => Demo::t('Administration', 'کاروباری کارگێڕی', 'الشؤون الإدارية'),
            'Public Relations & Media' => Demo::t('Public Relations & Media', 'پەیوەندییە گشتییەکان و ڕاگەیاندن', 'العلاقات العامة والإعلام'),
            'Procurement & Logistics' => Demo::t('Procurement & Logistics', 'کڕین و گواستنەوە', 'المشتريات والخدمات اللوجستية'),
            'Legal Affairs' => Demo::t('Legal Affairs', 'کاروباری یاسایی', 'الشؤون القانونية'),
            'Citizen Services' => Demo::t('Citizen Services', 'خزمەتگوزاری هاووڵاتیان', 'خدمات المواطنين'),
        ];

        $structure = [
            'Governor\'s Office' => ['Administration', 'Human Resources', 'Finance & Accounting', 'Information Technology', 'Public Relations & Media', 'Legal Affairs', 'Citizen Services'],
            'Ministry of Health' => ['Administration', 'Finance & Accounting', 'Information Technology', 'Citizen Services'],
            'Ministry of Education' => ['Public Relations & Media', 'Procurement & Logistics'],
            'Ministry of Finance' => array_keys($departmentNames),
        ];

        $headsOfEstimates = ['Governor\'s Office' => '10', 'Ministry of Health' => '35', 'Ministry of Education' => '45', 'Ministry of Finance' => '55'];

        foreach (Ministry::all() as $ministry) {
            $ministry->update(['head_of_estimates' => $headsOfEstimates[$ministry->getTranslation('name', 'en')] ?? null]);

            foreach ($structure[$ministry->getTranslation('name', 'en')] ?? [] as $departmentName) {
                $ministry->departments()->create(['name' => $departmentNames[$departmentName]]);
            }
        }

        $positions = [
            Demo::t('General Manager', 'بەڕێوەبەری گشتی', 'المدير العام'),
            Demo::t('HR Manager', 'بەڕێوەبەری سەرچاوەی مرۆیی', 'مدير الموارد البشرية'),
            Demo::t('HR Officer', 'کارگێری سەرچاوەی مرۆیی', 'موظف موارد بشرية'),
            Demo::t('Chief Accountant', 'سەرۆک ژمێریار', 'رئيس الحسابات'),
            Demo::t('Accountant', 'ژمێریار', 'محاسب'),
            Demo::t('IT Manager', 'بەڕێوەبەری تەکنەلۆژیا', 'مدير تكنولوجيا المعلومات'),
            Demo::t('Software Engineer', 'ئەندازیاری سۆفتوێر', 'مهندس برمجيات'),
            Demo::t('Network Administrator', 'بەڕێوەبەری تۆڕ', 'مسؤول الشبكات'),
            Demo::t('Operations Manager', 'بەڕێوەبەری کاروبارەکان', 'مدير العمليات'),
            Demo::t('Sales Representative', 'نوێنەری فرۆشتن', 'مندوب مبيعات'),
            Demo::t('Marketing Specialist', 'پسپۆری بازاڕکردن', 'أخصائي تسويق'),
            Demo::t('Warehouse Supervisor', 'سەرپەرشتیاری کۆگا', 'مشرف المخزن'),
            Demo::t('Legal Advisor', 'ڕاوێژکاری یاسایی', 'مستشار قانوني'),
            Demo::t('Customer Support Agent', 'کارمەندی پشتگیری کڕیار', 'موظف دعم العملاء'),
            Demo::t('Driver', 'شۆفێر', 'سائق'),
        ];

        foreach ($positions as $name) {
            Position::create(['name' => $name]);
        }

        $this->setDefaultManagers([
            'HR Manager' => 'General Manager',
            'Chief Accountant' => 'General Manager',
            'IT Manager' => 'General Manager',
            'Operations Manager' => 'General Manager',
            'Legal Advisor' => 'General Manager',
            'HR Officer' => 'HR Manager',
            'Accountant' => 'Chief Accountant',
            'Software Engineer' => 'IT Manager',
            'Network Administrator' => 'IT Manager',
            'Sales Representative' => 'Operations Manager',
            'Marketing Specialist' => 'Operations Manager',
            'Warehouse Supervisor' => 'Operations Manager',
            'Customer Support Agent' => 'Operations Manager',
            'Driver' => 'Operations Manager',
        ]);

        // Codes must match the badge colours in EmployerResource::table(),
        // which treats employment status as a lifecycle state.
        $statuses = [
            ['code' => 'active', 'name' => Demo::t('Active', 'چالاک', 'نشط')],
            ['code' => 'suspended', 'name' => Demo::t('Suspended', 'هەڵپەسێردراو', 'موقوف')],
            ['code' => 'resigned', 'name' => Demo::t('Resigned', 'دەستلەکارکێشانەوە', 'مستقيل')],
            ['code' => 'terminated', 'name' => Demo::t('Terminated', 'دەرکراو', 'منتهية خدمته')],
            ['code' => 'future_hired', 'name' => Demo::t('Future Hired', 'دامەزراندنی داهاتوو', 'تعيين مستقبلي')],
        ];

        foreach ($statuses as $status) {
            EmploymentStatus::create($status);
        }
    }

    /**
     * Who each position reports to by default, by English name.
     *
     * @param  array<string, string>  $reportsTo
     */
    private function setDefaultManagers(array $reportsTo): void
    {
        $ids = Position::all()->mapWithKeys(fn (Position $position): array => [$position->getTranslation('name', 'en') => $position->id]);

        foreach ($reportsTo as $position => $manager) {
            Position::whereKey($ids[$position] ?? 0)->update(['reports_to_position_id' => $ids[$manager] ?? null]);
        }
    }
}
