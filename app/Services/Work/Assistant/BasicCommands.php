<?php

namespace App\Services\Work\Assistant;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Understands the common requests in Hindi, Hinglish and English without an AI model,
 * and puts the results of actions into words.
 */
class BasicCommands
{
    private const DAYS = [
        'monday' => 'monday|somvar|somwar|mande|सोमवार|मंडे', 'tuesday' => 'tuesday|mangalvar|mangalwar|मंगलवार|ट्यूसडे', 'wednesday' => 'wednesday|budhvar|budhwar|बुधवार|वेडनेसडे',
        'thursday' => 'thursday|guruvar|guruwar|गुरुवार|थर्सडे', 'friday' => 'friday|shukravar|shukrawar|शुक्रवार|फ्राइडे', 'saturday' => 'saturday|shanivar|shaniwar|शनिवार|सैटरडे', 'sunday' => 'sunday|ravivar|raviwar|रविवार|संडे',
    ];

    private const MAKE = '(?:bana\s?a?\s?(?:do|dijiye|de|na)|banao|add\s(?:kar\s?do|karo|kar\sdijiye)|daal\s?do|jod\s?do|बना\s?(?:दो|दीजिए|दे|ना)|बनाओ|जोड़\s?(?:दो|ो)|ऐड\s?(?:कर\s?दो|करो)|डाल\s?दो)';

    private const DO_IT = '(?:karo|kar\s?do|kar\sdijiye|kar\slo|करो|कर\s?दो|कर\sदीजिए|कर\sलो)';

    private const STAGES = [
        'lead' => 'lead|लीड', 'qualified' => 'qualified|qualify|क्वालिफाइड', 'proposal' => 'proposal|प्रपोजल|प्रपोज़ल',
        'meeting' => 'meeting|मीटिंग', 'won' => 'won|win|jeet|वॉन|विन|जीत', 'lost' => 'lost|loss|लॉस्ट|लॉस',
    ];

    /** Hindi words for pages whose titles are in English. */
    private const PAGES = [
        'पाइपलाइन' => 'Sales Pipeline', 'चेकलिस्ट' => 'My Checklist', 'क्लाइंट' => 'Clients', 'क्लाइंट्स' => 'Clients', 'प्रोजेक्ट' => 'Projects', 'प्रोजेक्ट्स' => 'Projects',
        'मीटिंग' => 'Meetings', 'मीटिंग्स' => 'Meetings', 'अटेंडेंस' => 'Attendance', 'डैशबोर्ड' => 'Dashboard', 'चैट' => 'Chat Window',
        'checklist' => 'My Checklist', 'team' => 'Employee Management', 'leads' => 'Leads', 'leave' => 'Leave', 'users' => 'Users',
    ];

    /**
     * @return array{0: ?string, 1: array}
     */
    public function understand(string $text): array
    {
        $text = preg_replace(['/\s+/u', '/^[\s."“”]+|[\s.।!?"“”]+$/u'], [' ', ''], $text);

        if ($task = $this->task($text)) {
            return ['createTask', $task];
        }

        if ($command = $this->command($text)) {
            return $command;
        }

        $date = preg_match('/\b(yesterday)\b/iu', $text) ? ['date' => now()->subDay()->toDateString()] : [];

        return match (true) {
            $this->has($text, 'brief|briefing|summary|ब्रीफ|सारांश') => ['getBriefing', []],
            $this->has($text, 'attendance|late|absent|present|hazri|haziri|haajri|अटेंडेंस|अटेंडेंट्स|अटेंडेस|हाज़िरी|हाजिरी|उपस्थिति|लेट|एब्सेंट|अबसेंट|अनुपस्थित|प्रेजेंट|प्रेज़ेंट') => ['getAttendance', $date],
            $this->has($text, 'pipeline|deal|deals|sales|पाइपलाइन|डील|डील्स|सेल्स') => ['getPipeline', []],
            $this->has($text, 'project|projects|प्रोजेक्ट|प्रोजेक्ट्स') => ['getProjects', $this->has($text, 'payment|due|baaki|baki|पेमेंट|बाकी') ? ['state' => 'due'] : []],
            $this->has($text, 'client|clients|क्लाइंट|क्लाइंट्स') => ['getClients', []],
            $this->has($text, 'meeting|meetings|मीटिंग|मीटिंग्स') => ['getMeetings', []],
            $this->has($text, 'checklist|checklists|task|tasks|pending|चेकलिस्ट|टास्क|पेंडिंग|काम') => ['getChecklist', $this->whose($text)],
            default => [null, []],
        };
    }

    public function help(string $language): string
    {
        return $this->say($language,
            'मैं यह नहीं समझ पाया। आप अटेंडेंस, चेकलिस्ट, पाइपलाइन, प्रोजेक्ट या मीटिंग पूछ सकते हैं, या कहें: टास्क बना दो कि क्लाइंट को कॉल करना है।',
            'Main yeh samajh nahi paaya. Aap attendance, checklist, pipeline, project ya meeting pooch sakte hain, ya kahiye: task bana do ki client ko call karna hai.',
            'I did not understand that. Ask about attendance, checklists, the pipeline, projects or meetings, or say: add a task to call the client.');
    }

    public function needsKey(string $language): string
    {
        return $this->say($language,
            'मेरा AI अभी बंद है, इसलिए मैं सिर्फ़ कुछ आसान काम समझता हूँ। चैटबॉट सेटिंग्स में Gemini key जोड़ने पर मैं पूरे प्रोजेक्ट का काम कर सकूँगा।',
            'Mera AI abhi band hai, isliye main sirf kuch aasaan kaam samajhta hoon. Chatbot Settings mein Gemini key add karne par main poore project ka kaam kar sakunga.',
            'My AI is switched off, so I only understand a few simple requests. Add a Gemini key in Chatbot Settings and I can work with the whole project.');
    }

    public function confirm(string $language): string
    {
        return $this->say($language, 'स्क्रीन पर देख लीजिए। क्या मैं यह कर दूँ?', 'Screen par dekh lijiye. Kya main yeh kar doon?', 'Please check the screen. Shall I go ahead?');
    }

    public function typeSecret(string $language): string
    {
        return $this->say($language, 'स्क्रीन के बॉक्स में पासवर्ड लिखकर Yes दबाइए।', 'Screen ke box mein password type karke Yes dabaiye.', 'Type the password in the box on screen, then press Yes.');
    }

    public function cancelled(string $language): string
    {
        return $this->say($language, 'ठीक है, कुछ नहीं बदला।', 'Theek hai, kuch nahi badla.', 'Okay, nothing was changed.');
    }

    /** @param  array<array{change: string, error?: string}>  $results */
    public function outcome(array $results, string $language): string
    {
        return collect($results)->map(fn (array $r): string => isset($r['error'])
            ? $this->say($language, 'नहीं हुआ', 'Nahi hua', 'Not done').": {$r['change']}. {$r['error']}"
            : $this->say($language, 'हो गया', 'Ho gaya', 'Done').": {$r['change']}.")->join(' ');
    }

    /** Whether the whole message is a yes (true) or a no (false) to a change that is waiting. */
    public function decision(string $text): ?bool
    {
        $text = mb_strtolower(trim(preg_replace('/[\s,.।!]+/u', ' ', $text)));
        $yes = 'yes|yeah|yep|ok|okay|sure|confirm|go ahead|do it|haan|han|haa|ha|ji|theek hai|thik hai|kar do|kardo|karo|हाँ|हां|जी|ठीक है|कर दो|करो';
        $no = 'no|nope|cancel|stop|nahi|nahin|mat karo|rehne do|नहीं|मत करो|रहने दो|कैंसिल';

        return match (true) {
            (bool) preg_match("/^(?:$yes)(?: (?:$yes))*$/u", $text) => true,
            (bool) preg_match("/^(?:$no)(?: (?:$no))*$/u", $text) => false,
            default => null,
        };
    }

    public function describe(string $name, array $d, string $language): string
    {
        if (isset($d['error'])) {
            return ($d['reason'] ?? null) === 'permission'
                ? $this->say($language, 'आपके पास इसकी अनुमति नहीं है।', 'Aapke paas iski permission nahi hai.', 'You do not have permission for this.')
                : $d['error'];
        }

        return match ($name) {
            'getAttendance' => $this->attendance($d, $language),
            'getChecklist' => $this->checklist($d, $language),
            'getPipeline' => $this->pipeline($d, $language),
            'getProjects' => $this->say($language,
                "{$d['counts']['active']} प्रोजेक्ट चल रहे हैं, {$d['counts']['due']} डिलीवर हो गए पर पेमेंट बाकी है, और {$d['counts']['completed']} पूरे हो चुके हैं।",
                "{$d['counts']['active']} project chal rahe hain, {$d['counts']['due']} deliver ho gaye par payment baaki hai, aur {$d['counts']['completed']} complete ho chuke hain.",
                "{$d['counts']['active']} projects are in progress, {$d['counts']['due']} are delivered with payment due, and {$d['counts']['completed']} are completed."),
            'getClients' => $this->say($language, "{$d['active']} एक्टिव क्लाइंट हैं।", "{$d['active']} active client hain.", "There are {$d['active']} active clients."),
            'getMeetings' => $this->meetings($d, $language),
            'createTask' => $this->created($d, $language),
            'completeTask' => $this->say($language, "हो गया: {$d['completed']}।", "Ho gaya: {$d['completed']}.", "Done: {$d['completed']}."),
            'createMeeting' => $this->say($language, "मीटिंग तय कर दी है: {$d['arranged']}।", "Meeting set kar di hai: {$d['arranged']}.", "The meeting is arranged: {$d['arranged']}."),
            'createClient' => $this->say($language, "क्लाइंट जोड़ दिया है: {$d['client']}।", "Client add kar diya hai: {$d['client']}.", "Client added: {$d['client']}."),
            'createDeal' => $this->say($language, "डील जोड़ दी है: {$d['deal']}, ".rupees($d['value']).'।', "Deal add kar di hai: {$d['deal']}, ".rupees($d['value']).'.', "Deal added: {$d['deal']}, ".rupees($d['value']).'.'),
            'updateDeal' => $this->say($language, "{$d['deal']} अब {$d['stage']} में है।", "{$d['deal']} ab {$d['stage']} mein hai.", "{$d['deal']} is now in {$d['stage']}."),
            'createProject' => $this->say($language, "प्रोजेक्ट जोड़ दिया है: {$d['project']}।", "Project add kar diya hai: {$d['project']}.", "Project added: {$d['project']}."),
            'updateProject' => $this->say($language, "{$d['project']} बदल दिया है।", "{$d['project']} update kar diya hai.", "{$d['project']} is updated."),
            'checkIn' => $this->say($language, "आपका चेक इन {$d['checked_in']} पर हो गया है।", "Aapka check in {$d['checked_in']} par ho gaya hai.", "You are checked in at {$d['checked_in']}."),
            'checkOut' => $this->say($language, "आपका चेक आउट {$d['checked_out']} पर हो गया है।", "Aapka check out {$d['checked_out']} par ho gaya hai.", "You are checked out at {$d['checked_out']}."),
            'requestLeave' => $this->say($language, "छुट्टी की रिक्वेस्ट भेज दी है: {$d['leave']}।", "Leave request bhej di hai: {$d['leave']}.", "Leave request sent: {$d['leave']}."),
            'openPage' => $this->say($language, "{$d['opening']} खोल रहा हूँ।", "{$d['opening']} khol raha hoon.", "Opening {$d['opening']}."),
            'getBriefing' => implode(' ', array_filter([
                isset($d['attendance']) ? $this->attendance($d['attendance'], $language) : null,
                isset($d['team_checklists']) ? $this->checklist($d['team_checklists'], $language) : null,
                isset($d['pipeline']) ? $this->pipeline($d['pipeline'], $language) : null,
                $this->checklist($d['my_work'], $language),
                $this->meetings($d['meetings'], $language),
            ])),
        };
    }

    /**
     * Other things to do: "add client Lotus", "Website deal ko won karo", "mera check in karo", "pipeline kholo"
     *
     * @return array{0: string, 1: array}|null
     */
    private function command(string $text): ?array
    {
        [$make, $do] = [self::MAKE, self::DO_IT];
        $add = '(?:please\s)?(?:add|create|make)\s(?:a\s|an\s)?(?:new\s)?';
        $new = '(?:ek\s|एक\s)?(?:naya\s|nayi\s|new\s|नया\s|नई\s)?';
        $stages = implode('|', self::STAGES);
        $patterns = [
            'checkIn' => ["/^(?:please\s|mera\s|meri\s|मेरा\s)?(?:check\s?in|चेक\s?इन)(?:\sme)?(?:\s$do)?$/iu"],
            'checkOut' => ["/^(?:please\s|mera\s|meri\s|मेरा\s)?(?:check\s?out|चेक\s?आउट)(?:\sme)?(?:\s$do)?$/iu"],
            'newUser' => ["/^{$add}user$/iu", "/^$new(?:user|यूज़र|यूजर)\s$make$/iu"],
            'createClient' => ["/^{$add}client\s(?:called\s|named\s)?(?<name>.+)$/iu", "/^$new(?:client|क्लाइंट)\s(?<name>.+?)\s$make$/iu", "/^(?<name>.+?)\s(?:ko|को)\s(?:client|क्लाइंट)\s$make$/iu"],
            'createDeal' => ["/^{$add}deal\s(?:called\s|named\s|for\s)?(?<title>.+)$/iu", "/^$new(?:deal|डील)\s(?<title>.+?)\s$make$/iu", "/^(?<title>.+?)\s(?:ki|की)\s(?:deal|डील)\s$make$/iu"],
            'updateDeal' => [
                "/^(?:move|mark)\s(?:the\s)?(?:deal\s)?(?<deal>.+?)(?:\sdeal)?\s(?:to|as)\s(?<stage>$stages)$/iu",
                "/^(?<deal>.+?)(?:\s(?:wali\s)?deal|\s(?:वाली\s)?डील)?\s(?:ko|को)\s(?<stage>$stages)\s(?:me\s|mein\s|में\s)?(?:move\s)?$do$/iu",
            ],
            'completeTask' => ["/^(?:mark|tick)\s(?:off\s)?(?<title>.+?)\s(?:as\s)?(?:done|complete|completed)$/iu", "/^(?<title>.+?)\s(?:ho\s?gaya|ho\s?gayi|complete\s$do|done\s$do|हो\s?गया|हो\s?गई|पूरा\s$do)$/iu"],
            'openPage' => ["/^(?:open|go\sto)\s(?:the\s|my\s)?(?<page>.+?)(?:\spage)?$/iu", "/^(?:meri\s|mera\s)?(?<page>.+?)(?:\spage|\sपेज)?\s(?:kholo|khol\s?do|open\s$do|खोलो|खोल\s?दो|ओपन\s$do)$/iu"],
        ];

        foreach ($patterns as $name => $options) {
            foreach ($options as $pattern) {
                if (! preg_match($pattern, $text, $m)) {
                    continue;
                }

                return match ($name) {
                    'newUser' => ['openPage', ['page' => 'New user']],
                    'createClient' => [$name, ['name' => $m['name']]],
                    'createDeal' => [$name, $this->deal($m['title'])],
                    'updateDeal' => [$name, ['deal' => $m['deal'], 'stage' => array_key_first(array_filter(self::STAGES, fn (string $words): bool => $this->has($m['stage'], $words)))]],
                    'completeTask' => [$name, ['title' => $m['title']]],
                    'openPage' => [$name, ['page' => self::PAGES[mb_strtolower($m['page'])] ?? $m['page']]],
                    default => [$name, []],
                };
            }
        }

        return null;
    }

    /** "Website 50 hazaar ki" is a deal called Website, worth 50000 */
    private function deal(string $text): array
    {
        $units = ['k|hazaar|hazar|thousand|हज़ार|हजार' => 1000, 'lakh|lac|लाख' => 100000, 'crore|करोड़' => 10000000];
        $words = implode('|', array_keys($units));

        if (! preg_match("/^(?<title>.+?)\s(?:for\s|worth\s)?(?:₹|rs\.?\s?)?(?<number>\d[\d,]*(?:\.\d+)?)(?:\s?(?<unit>$words))?(?:\s(?:rupees|rupaye|रुपये))?(?:\s(?:ki|ka|की|का))?$/iu", $text, $m)) {
            return ['title' => $text];
        }

        $value = (float) str_replace(',', '', $m['number']);
        foreach ($units as $unit => $times) {
            $value *= ($m['unit'] ?? '') !== '' && $this->has($m['unit'], $unit) ? $times : 1;
        }

        return ['title' => $m['title'], 'value' => $value];
    }

    /**
     * "ek task bana do ki ...", "Asha ki checklist me ... add karo", "add a task to ... for Asha"
     */
    private function task(string $text): ?array
    {
        $noun = '(?:task|kaam|todo|टास्क|काम)';
        $make = self::MAKE;
        $patterns = [
            // For someone: their checklist or task list comes first
            "/^(?<who>.+?)\s(?:ki|ke|की|के)\s(?<list>checklist|चेकलिस्ट|tasks?|टास्क)\s(?:me|mein|mai|में|मे)\s(?<title>.+?)\s$make$/iu",
            "/^(?<who>.+?)\s(?:ke liye|के लिए)\s(?:ek\s|एक\s)?$noun\s$make\s?(?:ki|कि|की|:)?\s(?<title>.+)$/iu",
            "/^(?:mera\s|mere liye\s|मेरा\s|मेरे लिए\s)?(?:ek\s|एक\s)?(?:personal\s|पर्सनल\s)?$noun\s$make\s?(?:ki|कि|की|:)?\s(?<title>.+)$/iu",
            "/^(?<title>.+?)\s(?:ka|ki|का|की)\s$noun\s$make$/iu",
            '/^(?:please\s)?(?:add|create|make)\s(?<title>.+?)\sto\s(?<who>my|[\p{L}\s]+?)(?:\'s)?\s(?<list>(?:daily\s)?checklist)$/iu',
            '/^(?:please\s)?(?:add|create|make)\s(?:me\s)?(?:a\s|an\s)?(?:new\s|personal\s)*task\s(?:for\s(?<who>[\p{L}\s]+?)\s)?(?:to|that|:)\s(?<title>.+)$/iu',
            '/^remind\sme\sto\s(?<title>.+)$/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $who = trim($m['who'] ?? '');

                return array_filter([
                    'title' => Str::ucfirst(trim($m['title'])),
                    'person' => $who === '' || preg_match('/^(my|mine|meri|mere|mera|मेरी|मेरे|मेरा)$/iu', $who) ? 'me' : $who,
                    'daily' => (bool) preg_match('/checklist|चेकलिस्ट/iu', $m['list'] ?? ''),
                    'due_on' => $this->day($m['title']),
                ]);
            }
        }

        return null;
    }

    private function day(string $text): ?string
    {
        $today = CarbonImmutable::today();

        foreach (self::DAYS as $day => $words) {
            if ($this->has($text, $words)) {
                return $today->next($day)->toDateString();
            }
        }

        return match (true) {
            $this->has($text, 'today|aaj|आज') => $today->toDateString(),
            $this->has($text, 'tomorrow|kal|कल') => $today->addDay()->toDateString(),
            default => null,
        };
    }

    private function whose(string $text): array
    {
        if ($this->has($text, 'my|mine|meri|mere|mera|मेरी|मेरे|मेरा')) {
            return ['person' => 'me'];
        }

        $words = preg_split('/[^\p{L}\p{M}]+/u', mb_strtolower($text));
        $named = User::where('status', true)->pluck('name')->filter(fn (string $name): bool => in_array(mb_strtolower(Str::before($name, ' ')), $words, true));

        return $named->count() === 1 ? ['person' => $named->first()] : [];
    }

    /** Whole words only. \b does not work after Hindi vowel signs. */
    private function has(string $text, string $words): bool
    {
        return (bool) preg_match("/(?<![\p{L}\p{M}])(?:$words)(?![\p{L}\p{M}])/iu", $text);
    }

    private function say(string $language, string $hindi, string $hinglish, string $english): string
    {
        return match ($language) { 'hi' => $hindi, 'en' => $english, default => $hinglish };
    }

    private function attendance(array $d, string $language): string
    {
        $total = count($d['people']);

        if (! $total) {
            return $this->say($language, 'अभी कोई कर्मचारी नहीं जोड़ा गया है।', 'Abhi koi employee add nahi hua hai.', 'No employees have been added yet.');
        }

        $names = fn (string $status): string => collect($d['people'])->where('status', $status)->pluck('name')->join(', ');
        $count = fn (string $status): int => $d['counts'][$status] ?? 0;
        $in = $count('on time') + $count('late');
        $parts = [$this->say($language, "$total में से $in लोग आए हैं।", "$total mein se $in log aaye hain.", "$in of $total people are in.")];

        foreach ([
            'late' => ['लेट', 'Late', 'Late'],
            'not in yet' => ['अभी नहीं आए', 'Abhi nahi aaye', 'Not in yet'],
            'absent' => ['एब्सेंट', 'Absent', 'Absent'],
            'on leave' => ['छुट्टी पर', 'Chhutti par', 'On leave'],
        ] as $status => $labels) {
            if ($count($status)) {
                $parts[] = $this->say($language, ...$labels).': '.$names($status).'.';
            }
        }

        return implode(' ', $parts);
    }

    private function checklist(array $d, string $language): string
    {
        if (isset($d['people'])) {
            if (! $d['total']) {
                return $this->say($language, 'अभी टीम की कोई चेकलिस्ट नहीं है।', 'Abhi team ki koi checklist nahi hai.', 'The team has no checklists yet.');
            }
            $percent = round($d['done'] / $d['total'] * 100);
            $left = collect($d['people'])->filter(fn (array $p): bool => $p['done'] < $p['total'])->pluck('name')->join(', ');

            return $this->say($language, "टीम की $percent% चेकलिस्ट पूरी है।", "Team ki $percent% checklist complete hai.", "$percent% of the team's checklist is done.")
                .($left ? ' '.$this->say($language, 'बाकी', 'Baaki', 'Still pending').": $left." : '');
        }

        $pending = count($d['pending']);
        $tasks = count($d['open_tasks']);

        return $d['is_me']
            ? $this->say($language, "आपकी चेकलिस्ट में $pending काम बाकी हैं और $tasks टास्क खुले हैं।", "Aapki checklist mein $pending kaam baaki hain aur $tasks task open hain.", "You have $pending checklist items left and $tasks open tasks.")
            : $this->say($language, "{$d['name']} के $pending काम बाकी हैं और $tasks टास्क खुले हैं।", "{$d['name']} ke $pending kaam baaki hain aur $tasks task open hain.", "{$d['name']} has $pending checklist items left and $tasks open tasks.");
    }

    private function pipeline(array $d, string $language): string
    {
        $open = rupees($d['open_value']);
        $won = rupees($d['won_value']);

        return $this->say($language,
            "{$d['open']} डील खुली हैं, कुल $open की। इस महीने {$d['won_count']} डील जीती हैं, $won की।",
            "{$d['open']} deal open hain, total $open ki. Is mahine {$d['won_count']} deal jeeti hain, $won ki.",
            "{$d['open']} deals are open, worth $open. {$d['won_count']} won this month, worth $won.");
    }

    private function meetings(array $d, string $language): string
    {
        if (! $d['meetings']) {
            return $this->say($language, 'कोई मीटिंग तय नहीं है।', 'Koi meeting set nahi hai.', 'You have no meetings arranged.');
        }

        $next = $d['meetings'][0];
        $when = CarbonImmutable::parse($next['starts_at'])->format('j M, g:i a');

        return $this->say($language, "अगली मीटिंग {$next['title']}, $when पर है।", "Agli meeting {$next['title']}, $when par hai.", "Your next meeting is {$next['title']}, $when.");
    }

    private function created(array $d, string $language): string
    {
        $due = $d['due_on'] ? ' ('.CarbonImmutable::parse($d['due_on'])->format('l, j M').')' : '';
        $what = "{$d['created']}$due";
        $list = $d['daily'] ? ['रोज़ की चेकलिस्ट में', 'daily checklist mein', 'daily checklist'] : ['टास्क में', 'tasks mein', 'tasks'];

        return $d['is_me']
            ? $this->say($language, "आपके {$list[0]} जोड़ दिया है: {$what}।", "Aapke {$list[1]} add kar diya hai: $what.", "Added to your {$list[2]}: $what.")
            : $this->say($language, "{$d['for']} के {$list[0]} जोड़ दिया है: {$what}।", "{$d['for']} ke {$list[1]} add kar diya hai: $what.", "Added to the {$list[2]} of {$d['for']}: $what.");
    }
}
