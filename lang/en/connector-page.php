<?php

return [
    'meta_title' => 'Use TripSpoiler in Claude and ChatGPT | TripSpoiler',
    'meta_description' => 'Connect TripSpoiler to Claude or ChatGPT: find tours, tickets and travel guides for your city trip right inside your AI assistant. Free, read-only, no account.',
    'eyebrow' => 'AI assistants',
    'title' => 'TripSpoiler in your AI assistant',
    'desc' => 'Ask Claude or ChatGPT what to do in a city and get our hand-picked tours, tickets and travel guides, with links to the full TripSpoiler page.',
    'updated' => 'Last updated',
    'toc' => 'On this page',
    'summary_title' => 'In short',
    's1' => 'Free, no account or sign-in needed.',
    's2' => 'Read-only: it only searches what is published on tripspoiler.com.',
    's3' => 'Works in 12 languages.',
    's4' => 'We do not store your searches.',
    'sections' => [
        'what' => ['What it does', "The TripSpoiler connector lets your AI assistant search our site while you plan a trip. It can:\n- find tours, skip-the-line tickets, city passes and audio guides in a city or for a sight,\n- open one of them and tell you what is included, where you meet, the cancellation terms and the FAQs,\n- search our travel guides and attraction pages for practical answers (airport to city transport, opening hours, dress codes, itineraries),\n- list the cities we cover.\nEvery answer includes the TripSpoiler page link, where you can read more and check availability."],
        'claude' => ['Add it to Claude', "If TripSpoiler is listed in the Claude connector directory, open Settings › Connectors › Browse connectors, search for TripSpoiler and select Connect.\nTo add it by hand: open Settings › Connectors › Add custom connector and enter:\n- Name: TripSpoiler\n- Remote MCP server URL: https://admin.tripspoiler.com/mcp/site\nNo sign-in is needed. Then turn the connector on in a chat and ask a travel question."],
        'chatgpt' => ['Use it in ChatGPT', "Once the TripSpoiler app is published in the ChatGPT app directory, you can find it there by name.\nUntil then, ChatGPT users with developer mode can add it as a custom app: create a new app or connector, enter the server URL https://admin.tripspoiler.com/mcp/site and choose no authentication."],
        'tools' => ['Tools', "- List cities (list_cities): the cities we cover, with country, number of tours and the city guide link.\n- Search tours and tickets (search_activities): by keywords and/or city; returns name, city, duration, a short summary and the page link.\n- Get tour details (get_activity): description, highlights, what is included and excluded, meeting point, good to know, cancellation, FAQs and the page link.\n- Search travel guides (search_guides): blog articles and attraction guides by keywords, optionally for one city.\nAll tools are read-only. Each accepts an optional language code (en, de, fr, es, it, pt, ru, tr, ar, ja, ko, zh)."],
        'prompts' => ['Example questions', "- What can I do in Prague? Show me some tours and tickets.\n- Is there a Colosseum ticket with an audio guide in Rome?\n- How do I get from Prague airport to the city centre?\n- What is included in the Vltava river cruise and where do we meet?\n- Which cities does TripSpoiler cover?"],
        'data' => ['Your data', "The assistant sends us only the search words, the language and, when you open one, the tour or guide you picked. We do not receive your name, email, chat history or account details. We do not store these searches or use them for advertising. Your IP address is used for one minute to limit too many requests. Full details are in our privacy policy: https://tripspoiler.com/en/privacy"],
        'limits' => ['Good to know', "- Prices and availability change, so the connector does not return prices; check them on the linked page.\n- Bookings are made on our partners' websites, not inside the assistant. We may earn a commission; the price stays the same.\n- The service is limited to 60 requests per minute per user.\n- Problems or questions: write to info@tripspoiler.com or use our contact page."],
    ],
    'contact_title' => 'Something not working?',
    'contact_text' => 'Tell us which assistant you use and what you asked; we answer within one business day.',
    'contact_button' => 'Contact us',
];
