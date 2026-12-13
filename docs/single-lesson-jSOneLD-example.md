      "isAccessibleForFree": true,
      "isPartOf": {
        "@id": "https://4wp.dev/modules/woocommerce-development-module-1-wc-system/"
      },
      "hasPart": [
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#monday-1005-am",
          "@type": "WebPageElement",
          "name": "Monday, 10:05 AM"
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#goal",
          "@type": "WebPageElement",
          "name": "Goal"
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#key-concepts",
          "@type": "WebPageElement",
          "name": "Key concepts"
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#diagram",
          "@type": "WebPageElement",
          "name": "Diagram",
          "description": "Relationships between WooCommerce product, order and session tables.",
          "hasPart": {
            "@type": "ImageObject",
            "name": "WooCommerce database relationships",
            "contentUrl": "https://example.com/woocommerce-architecture-and-tables.png"
          }
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#code",
          "@type": "WebPageElement",
          "name": "Code",
          "hasPart": {
            "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#sql-example",
            "@type": "SoftwareSourceCode",
            "name": "List WooCommerce tables",
            "programmingLanguage": "SQL",
            "codeSampleType": "snippet",
            "text": "SHOW TABLES LIKE '%wc\\_%';\nSHOW TABLES LIKE '%woocommerce\\_%';\nSHOW TABLES LIKE '%actionscheduler\\_%';"
          }
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#common-mistakes",
          "@type": "WebPageElement",
          "name": "Common mistakes"
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#weak-and-strong-answer",
          "@type": "WebPageElement",
          "name": "Weak and strong answer"
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#practice",
          "@type": "LearningResource",
          "name": "Practice",
          "learningResourceType": "Exercise",
          "description": "Find a test order, its addresses and line items, then map their relationships and inspect the data with WP-CLI.",
          "mentions": {
            "@id": "https://example.com/wp-cli-simulator/#application"
          }
        },
        {
          "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#interview-questions",
          "@type": "WebPageElement",
          "name": "Interview Questions",
          "hasPart": [
            {
              "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#faq-1",
              "@type": "Question",
              "name": "What is wc_product_meta_lookup and why does it exist?",
              "acceptedAnswer": {
                "@type": "Answer",
                "text": "It stores product values such as price, stock, SKU and rating to support filtering and sorting with fewer joins against post metadata."
              }
            },
            {
              "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#faq-2",
              "@type": "Question",
              "name": "Where is a guest customer's cart stored?",
              "acceptedAnswer": {
                "@type": "Answer",
                "text": "The guest cart is stored in woocommerce_sessions. The browser cookie carries the session key."
              }
            },
            {
              "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#faq-3",
              "@type": "Question",
              "name": "Why does WooCommerce have its own Action Scheduler queue?",
              "acceptedAnswer": {
                "@type": "Answer",
                "text": "Action Scheduler stores jobs in the database, tracks their status and logs failures. WooCommerce uses it for work such as webhooks, analytics and migrations."
              }
            }
          ]
        }
      ]
    },
    {
      "@id": "https://example.com/wp-cli-simulator/#application",
      "@type": "WebApplication",
      "name": "WP-CLI Simulator",
      "url": "https://example.com/wp-cli-simulator/"
    }
  ]
}
