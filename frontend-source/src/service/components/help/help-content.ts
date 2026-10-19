/**
 * Help content definitions for the Siren admin interface.
 *
 * Content is organized by topic and supports both quick tooltips and
 * detailed drawer content with sections, images, and eventually videos.
 */

export type HelpTopic =
  // Core Concepts
  | 'what-is-collaborator'
  | 'what-is-program'
  | 'what-is-engagement'
  | 'what-is-conversion'
  | 'what-is-obligation'
  | 'what-is-transaction'
  | 'what-is-fulfillment'
  | 'what-is-distributor'
  | 'what-is-payout'
  // Collaborator Dashboard
  | 'collab-referral-code'
  | 'collab-referral-url'
  | 'collab-available-balance'
  | 'collab-pending-balance'
  | 'collab-this-month'
  | 'collab-lifetime-earnings'
  | 'collab-earnings'
  | 'collab-activity'
  | 'collab-activity-status'
  | 'collab-commission'
  | 'collab-payments'
  | 'collab-rewards'
  | 'collab-reward-status'
  | 'collab-engagements'
  | 'collab-engagement-type'
  | 'collab-coupons'
  | 'collab-metrics'
  | 'collab-metrics-score'
  | 'collab-metrics-rank'
  | 'collab-distribution'
  | 'collab-profile'
  | 'collab-dashboard-detail'
  // Performance Screen
  | 'collab-performance'
  | 'collab-performance-standing'
  | 'collab-performance-activity'
  | 'collab-performance-type'
  | 'collab-performance-converted'
  // Earnings Screen
  | 'collab-earnings-confirmed'
  | 'collab-earnings-estimated'
  | 'collab-earnings-pending'
  | 'collab-earnings-commissions'
  | 'collab-earnings-commission-amount'
  | 'collab-earnings-status'
  | 'collab-earnings-payments'
  // Attribution Models
  | 'attribution-model'
  | 'newest-engagement-wins'
  | 'oldest-engagement-wins'
  | 'every-engagement-wins'
  | 'evenly-shared-pool'
  | 'performance-shared-pool'
  | 'top-score-wins'
  | 'attribution-models-detail'
  // Incentive Structure
  | 'incentive-structure'
  | 'incentive-percentage'
  | 'incentive-fixed-per-transaction'
  | 'incentive-fixed-per-product'
  | 'incentive-fixed-per-lead'
  | 'incentive-structure-detail'
  // Commission Calculation
  | 'commission-calculation'
  | 'account-for-discounts'
  | 'account-for-fees'
  | 'account-for-shipping'
  | 'account-for-taxes'
  | 'commission-on-products'
  | 'line-item-filters'
  | 'filter-by-category'
  | 'filter-by-sku'
  | 'filter-by-type'
  | 'filter-collaborator-owned'
  // Engagement Types
  | 'engagement-weight'
  | 'engagement-calculation'
  | 'engagement-points'
  | 'engagement-cascade-layer'
  | 'site-visited'
  | 'blog-post-visited'
  | 'collaborator-product-sold'
  | 'manual-attribution'
  | 'coupon-code-used'
  | 'collaborator-form-submitted'
  | 'engagement-types-detail'
  // Programs & Groups
  | 'program-groups'
  | 'program-groups-detail'
  | 'expiration-days'
  // Collaborators
  | 'referral-code'
  | 'collaborator-status'
  // Distributors
  | 'distributor-metrics'
  | 'distributor-metrics-site-visit'
  | 'distributor-metrics-blog-visit'
  | 'distributor-metrics-product-sold'
  | 'distributor-metrics-form-submitted'
  | 'distributor-metrics-coupon-used'
  | 'distributor-schedule'
  | 'distributor-schedule-frequency'
  | 'distributor-amount'
  | 'distributor-calculation'
  | 'distributor-calculation-discounts'
  | 'distributor-calculation-fees'
  | 'distributor-calculation-products'
  | 'distributor-calculation-shipping'
  | 'distributor-calculation-taxes'
  | 'distributor-pool'
  | 'distributor-pool-equal'
  | 'distributor-pool-performance'
  | 'distributor-pool-top-score'
  | 'distributor-detail'
  // Engagements
  | 'engagement-status'
  // Conversions
  | 'conversion-status'
  | 'conversion-type'
  // Obligations
  | 'obligation-status'
  // Transactions
  | 'transaction-detail-type'
  | 'transaction-status'
  // Fulfillments
  | 'fulfillment-status'
  // Collaborator Groups
  | 'what-is-collaborator-group'
  | 'collaborator-group-name'
  | 'collaborator-group-description'
  | 'collaborator-group-structure'
  | 'collaborator-group-members'

export interface HelpTooltipContent {
  title: string
  summary: string
  image?: string
  learnMoreTopic?: HelpTopic
}

export interface HelpSection {
  heading?: string
  content: string
  image?: string
  video?: string
}

export interface HelpDrawerContent {
  title: string
  icon?: string
  sections: HelpSection[]
}

export type HelpContentItem = HelpTooltipContent | HelpDrawerContent

function isDrawerContent(content: HelpContentItem): content is HelpDrawerContent {
  return 'sections' in content
}

export { isDrawerContent }

/**
 * All help content indexed by topic.
 */
export const helpContent: Record<HelpTopic, HelpContentItem> = {
  // ============================================
  // Core Concepts
  // ============================================
  'what-is-collaborator': {
    title: 'What is a Collaborator?',
    summary:
      'A collaborator is anyone who promotes your products and earns commissions - affiliates, influencers, partners, or brand ambassadors. They use referral links and coupon codes to drive sales.',
    learnMoreTopic: 'what-is-collaborator',
  },

  'what-is-program': {
    title: 'What is a Program?',
    summary:
      'A program defines the rules for how collaborators earn commissions. It specifies which engagement types are tracked, how attribution works, and what the payout structure is.',
    learnMoreTopic: 'what-is-program',
  },

  'what-is-engagement': {
    title: 'What is an Engagement?',
    summary:
      'An engagement is a record of a customer interaction attributed to a collaborator - like clicking a referral link, using a coupon code, or visiting content. Engagements link collaborators to potential conversions.',
    learnMoreTopic: 'what-is-engagement',
  },

  'what-is-conversion': {
    title: 'What is a Conversion?',
    summary:
      'A conversion occurs when an engaged customer completes a desired action, like making a purchase. The system uses engagements to determine which collaborator(s) should be credited.',
    learnMoreTopic: 'what-is-conversion',
  },

  'what-is-obligation': {
    title: 'What is an Obligation?',
    summary:
      'An obligation is a record of money owed to a collaborator for a successful conversion. Obligations are created when attribution is resolved and approved, then paid out via fulfillments.',
    learnMoreTopic: 'what-is-obligation',
  },

  'what-is-transaction': {
    title: 'What is a Transaction?',
    summary:
      'A transaction represents a customer purchase or order from your store. Transactions contain line items (products, fees, discounts) that are used to calculate commissions.',
    learnMoreTopic: 'what-is-transaction',
  },

  'what-is-fulfillment': {
    title: 'What is a Fulfillment?',
    summary:
      'A fulfillment is a payment to a collaborator that settles one or more obligations. When you run a payout, obligations are grouped into fulfillments and marked as paid.',
    learnMoreTopic: 'what-is-fulfillment',
  },

  'what-is-distributor': {
    title: 'What is a Distributor?',
    summary:
      'A distributor is a parent account that manages multiple collaborators and receives their payouts. Useful for agencies, networks, or multi-level marketing structures.',
    learnMoreTopic: 'what-is-distributor',
  },

  'what-is-payout': {
    title: 'What is a Payout?',
    summary:
      'A payout is the process of paying collaborators for their approved obligations. Payouts group multiple obligations into fulfillments and mark them as paid.',
    learnMoreTopic: 'what-is-payout',
  },

  // ============================================
  // Attribution Models
  // ============================================
  'attribution-model': {
    title: 'Attribution Model',
    summary:
      'Determines how credit is assigned when multiple collaborators engage a customer before a conversion.',
    learnMoreTopic: 'attribution-model',
  },

  'newest-engagement-wins': {
    title: 'Last Touch Attribution',
    summary:
      'The last collaborator to engage with the customer before conversion receives the full reward. Best for simple programs where you want to credit the final touchpoint.',
    learnMoreTopic: 'newest-engagement-wins',
  },

  'oldest-engagement-wins': {
    title: 'First Touch Attribution',
    summary:
      'The first collaborator to engage with the customer receives the full reward. Best for valuing initial discovery and awareness.',
    learnMoreTopic: 'oldest-engagement-wins',
  },

  'every-engagement-wins': {
    title: 'Multi-Touch (All Get Paid)',
    summary:
      'Every collaborator receives the FULL commission amount. Often used as a passthrough for royalty-style programs where only one collaborator can ultimately win. Example: $100/order × 3 collaborators = $300 total payout.',
    learnMoreTopic: 'every-engagement-wins',
  },

  'evenly-shared-pool': {
    title: 'Equal Split',
    summary:
      'The reward is divided equally among all collaborators who engaged the customer. 3 collaborators = each gets 1/3.',
    learnMoreTopic: 'evenly-shared-pool',
  },

  'performance-shared-pool': {
    title: 'Performance Weighted',
    summary:
      'Rewards are distributed proportionally based on each collaborator\'s engagement weight. Higher weight = larger share of the reward.',
    learnMoreTopic: 'performance-shared-pool',
  },

  'top-score-wins': {
    title: 'Highest Score Wins',
    summary:
      'The collaborator with the highest total engagement score receives the full reward. Score = sum of all engagement weights.',
    learnMoreTopic: 'top-score-wins',
  },

  'attribution-models-detail': {
    title: 'Understanding Attribution Models',
    sections: [
      {
        heading: 'What is Attribution?',
        content:
          'Attribution determines how credit is assigned when multiple collaborators interact with a customer before they convert (make a purchase, sign up, etc.). Choosing the right model depends on what behavior you want to incentivize.',
      },
      {
        heading: 'Single-Winner Models',
        content:
          '**Last Touch (Newest Engagement Wins):** Credits the final collaborator before conversion. Simple and clear, but may undervalue awareness-building efforts.\n\n**First Touch (Oldest Engagement Wins):** Credits whoever first introduced the customer. Good for valuing discovery, but ignores nurturing efforts.\n\n**Highest Score Wins:** Credits the collaborator with the highest engagement score. Rewards consistent, high-quality engagement.',
      },
      {
        heading: 'Multi-Winner Models',
        content:
          '**Equal Split:** Divides the reward equally among all participating collaborators. A $100 commission split 3 ways = $33.33 each. Fair but doesn\'t distinguish effort levels.\n\n**Performance Weighted:** Distributes rewards based on engagement weights. A collaborator with weight 10 gets twice as much as one with weight 5. Total payout remains the same as single-winner.',
      },
      {
        heading: '⚠️ All Get Paid (Use With Caution)',
        content:
          '**IMPORTANT: This model pays the FULL commission to EVERY collaborator.**\n\nExample: If your commission is $100 per order and 3 collaborators have engagements, you will pay $300 total ($100 × 3 collaborators).\n\nWith percentage commissions (e.g., 10%), each collaborator receives the full 10% of the sale.\n\nThis model is often used as a passthrough for royalty or creator programs where only one collaborator ultimately wins, but you still want to attribute credit to every touch.\n\nThis model is appropriate for:\n- High-margin products where you want maximum reach\n- Programs where multi-touch incentives are valuable\n- Situations where collaboration between partners is encouraged\n\n**This is NOT a split.** If you want to divide commissions among collaborators, use "Equal Split" or "Performance Weighted" instead.',
      },
      {
        heading: 'Choosing a Model',
        content:
          'For most affiliate programs, **Last Touch** or **First Touch** work well. Use **Performance Weighted** when you have multiple engagement types (site visits, coupon codes, content) with different values. Use **Equal Split** for partner programs where you want to share credit fairly. Only use **All Get Paid** if you understand the cost implications.',
      },
    ],
  },

  // ============================================
  // Incentive Structure
  // ============================================
  'incentive-structure': {
    title: 'Incentive Structure',
    summary:
      'Defines how rewards are calculated when a conversion occurs. Choose between percentage-based or fixed payouts.',
    learnMoreTopic: 'incentive-structure',
  },

  'incentive-percentage': {
    title: 'Percentage of Transaction',
    summary:
      'Pay collaborators a percentage of the transaction total. For example, 10% of a $100 sale = $10 commission.',
    learnMoreTopic: 'incentive-percentage',
  },

  'incentive-fixed-per-transaction': {
    title: 'Fixed Per Transaction',
    summary:
      'Pay a fixed amount for each transaction regardless of order value. Good for subscription signups or lead generation.',
    learnMoreTopic: 'incentive-fixed-per-transaction',
  },

  'incentive-fixed-per-product': {
    title: 'Fixed Per Product',
    summary:
      'Pay a fixed amount for each product sold. 3 products at $5 each = $15 commission. Great for product-specific campaigns.',
    learnMoreTopic: 'incentive-fixed-per-product',
  },

  'incentive-fixed-per-lead': {
    title: 'Fixed Per Lead',
    summary:
      'Pay a fixed amount for each qualified lead. Used for lead generation programs where the goal is signups, not sales.',
    learnMoreTopic: 'incentive-fixed-per-lead',
  },

  'incentive-structure-detail': {
    title: 'Incentive Structures Explained',
    sections: [
      {
        heading: 'Choosing an Incentive Type',
        content:
          'The incentive type determines how much collaborators earn per conversion. The right choice depends on your business model and what you want to incentivize.',
      },
      {
        heading: 'Percentage of Transaction',
        content:
          '**Best for:** E-commerce with varying order values\n\nCollaborators earn a percentage of the transaction total. Higher-value orders mean higher commissions, which motivates collaborators to drive quality traffic.\n\n**Example:** 10% commission on a $200 order = $20 payout',
      },
      {
        heading: 'Fixed Per Transaction',
        content:
          '**Best for:** Subscriptions, memberships, or when order value is consistent\n\nCollaborators earn the same amount regardless of order size. This provides predictable costs and works well when the customer lifetime value matters more than initial order size.\n\n**Example:** $25 per signup, regardless of plan chosen',
      },
      {
        heading: 'Fixed Per Product',
        content:
          '**Best for:** Product launches, specific SKU promotions\n\nCollaborators earn per item sold. Great for promoting specific products or when you want to reward volume.\n\n**Example:** $5 per widget sold. Customer buys 3 widgets = $15 commission',
      },
      {
        heading: 'Fixed Per Lead',
        content:
          '**Best for:** Lead generation, free trial signups\n\nCollaborators earn when a lead is captured, not when a sale occurs. Useful for businesses with longer sales cycles.\n\n**Example:** $10 for each email signup or demo request',
      },
    ],
  },

  // ============================================
  // Commission Calculation
  // ============================================
  'commission-calculation': {
    title: 'Commission Calculation',
    summary:
      'Controls which parts of a transaction are included when calculating the commission amount.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-discounts': {
    title: 'Account for Discounts',
    summary:
      'When checked, discount amounts are subtracted from the transaction total before calculating commissions. A $100 order with a $20 discount = commission calculated on $80.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-fees': {
    title: 'Account for Fees',
    summary:
      'When checked, fee amounts (like handling fees) are included in the commission calculation. Useful when fees represent real revenue.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-shipping': {
    title: 'Account for Shipping',
    summary:
      'When checked, shipping costs are included in the commission calculation. Enable if you want to pay commissions on shipping revenue.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-taxes': {
    title: 'Account for Taxes',
    summary:
      'When checked, tax amounts are included in the commission calculation. Most programs exclude taxes since they\'re passed through to the government.',
    learnMoreTopic: 'commission-calculation',
  },

  'commission-on-products': {
    title: 'Commission on Products',
    summary:
      'Calculate commissions based on product line items. Enable this to pay commissions on the actual products sold rather than just the order total.',
    learnMoreTopic: 'commission-calculation',
  },

  'line-item-filters': {
    title: 'Line Item Filters',
    sections: [
      {
        heading: 'How Line Item Filters Work',
        content:
          'Line item filters let you control which products qualify for commissions. You can filter by category, SKU, product type, or ownership. All enabled filters work together (AND logic).',
      },
      {
        heading: 'Category Filter',
        content:
          'Restricts commissions to products in specific categories. Enter category slugs separated by commas. Products must be in ALL listed categories to qualify.',
      },
      {
        heading: 'SKU Filter',
        content:
          'Restricts commissions to products with specific SKUs. Enter SKUs separated by commas. Products matching ANY listed SKU qualify.',
      },
      {
        heading: 'Product Type Filter',
        content:
          'Restricts commissions to specific product types (Products, Subscriptions). Select the types you want to include.',
      },
      {
        heading: 'Collaborator Owned',
        content:
          'Only pay commissions on products owned by the collaborator. Useful for royalty programs where creators earn from their own product sales.',
      },
    ],
  },

  'filter-by-category': {
    title: 'Filter by Category',
    summary:
      'Only pay commissions on products in ALL of these categories. Enter category slugs separated by commas. Products must match every category to qualify.',
    learnMoreTopic: 'line-item-filters',
  },

  'filter-by-sku': {
    title: 'Filter by SKU',
    summary:
      'Only pay commissions on products matching ANY of these SKUs. Enter SKUs separated by commas. Useful for promoting specific products.',
    learnMoreTopic: 'line-item-filters',
  },

  'filter-by-type': {
    title: 'Filter by Product Type',
    summary:
      'Only pay commissions on specific product types. Select Products, Subscriptions, or both depending on what you want to be commissionable.',
    learnMoreTopic: 'line-item-filters',
  },

  'filter-collaborator-owned': {
    title: 'Collaborator Owned Only',
    summary:
      'Only pay commissions when the sold product is owned by the collaborator. Used for royalty programs where creators earn from their own product sales.',
    learnMoreTopic: 'line-item-filters',
  },

  // ============================================
  // Engagement Types
  // ============================================
  'engagement-weight': {
    title: 'Engagement Weight',
    summary:
      'A numeric score that represents how much this engagement type contributes to a collaborator\'s total score. Higher weights = more influence in performance-based attribution.',
    learnMoreTopic: 'engagement-weight',
  },

  'engagement-calculation': {
    title: 'Calculation',
    summary:
      'Decides how points are produced when this engagement (or metric) fires. Pick a strategy and fill in its inputs — for example, Fixed Points awards the same number to the triggering collaborator every time.',
  },

  'engagement-points': {
    title: 'Points',
    summary:
      'A score awarded to the collaborator when this engagement fires. Points roll up into the collaborator\'s total score for the program and feed score-based attribution models like Top Score Wins and the performance-weighted pool. Raising one engagement type\'s points makes it count for more relative to the others.',
  },

  'engagement-cascade-layer': {
    title: 'Points At Layer',
    summary:
      'Points awarded to each peer at this layer of the chain. Layer 1 is the peer nearest the triggering collaborator; higher layers reach further along the chain. Set a layer to 0 to stop the cascade — peers past that layer earn nothing.',
  },

  'site-visited': {
    title: 'Site Visited',
    summary:
      'Tracks when a customer visits your site through a collaborator\'s referral link. The most common engagement type for affiliate programs.',
    learnMoreTopic: 'site-visited',
  },

  'blog-post-visited': {
    title: 'Blog Post Visited',
    summary:
      'Tracks when a customer visits content written by a collaborator. Useful for content creator and influencer programs.',
    learnMoreTopic: 'blog-post-visited',
  },

  'collaborator-product-sold': {
    title: 'Collaborator Product Sold',
    summary:
      'Tracks when a customer purchases a product owned by the collaborator. Used for royalty programs where creators earn from their own products.',
    learnMoreTopic: 'collaborator-product-sold',
  },

  'manual-attribution': {
    title: 'Manual Attribution',
    summary:
      'Allows administrators to manually attribute a conversion to a collaborator. Useful for phone orders or special circumstances.',
    learnMoreTopic: 'manual-attribution',
  },

  'coupon-code-used': {
    title: 'Coupon Code Used',
    summary:
      'Tracks when a customer uses a coupon code assigned to a collaborator. A reliable attribution method that works across devices.',
    learnMoreTopic: 'coupon-code-used',
  },

  'collaborator-form-submitted': {
    title: 'Collaborator Form Submitted',
    summary:
      'Tracks when a form submission can be attributed to a collaborator. Useful for lead generation programs.',
    learnMoreTopic: 'collaborator-form-submitted',
  },

  'engagement-types-detail': {
    title: 'Understanding Engagement Types',
    sections: [
      {
        heading: 'What are Engagements?',
        content:
          'Engagements are records of how collaborators interact with customers before a conversion. Each engagement type represents a different way attribution can occur.',
      },
      {
        heading: 'Engagement Weights',
        content:
          'Each engagement type has a configurable weight (1-100). Weights affect attribution in two ways:\n\n1. **Performance Weighted pools:** Higher weights = larger share of rewards\n2. **Top Score Wins:** Total score = sum of all engagement weights',
      },
      {
        heading: 'Common Configurations',
        content:
          '**Basic Affiliate:** Enable "Site Visited" and "Coupon Code Used" with equal weights.\n\n**Content Creator:** Enable "Blog Post Visited" with higher weight than "Site Visited" to value content.\n\n**Royalty Program:** Enable "Collaborator Product Sold" to pay creators when their products sell.',
      },
    ],
  },

  // ============================================
  // Programs & Groups
  // ============================================
  'program-groups': {
    title: 'Program Groups',
    summary:
      'Groups related programs together to prevent double payouts. When a conversion occurs, only one program in the group triggers based on the group\'s attribution rules. A subscription\'s renewals follow the program and collaborator that won its first sale.',
    learnMoreTopic: 'program-groups',
  },

  'program-groups-detail': {
    title: 'Understanding Program Groups',
    sections: [
      {
        heading: 'Why Use Program Groups?',
        content:
          'Program groups prevent collaborators from being paid multiple times for the same conversion. Without groups, a customer referred by one program could also trigger rewards in another.',
      },
      {
        heading: 'How It Works',
        content:
          'When programs are in a group, only ONE program can reward a conversion. The group\'s resolver type determines which program wins when multiple could apply.\n\n**Example:** A collaborator has both "Site Visited" and "Coupon Code Used" engagements. If both are in the same group with "Last Touch" attribution, only the most recent engagement earns the reward.\n\n**Renewals:** The group decides once, at the first sale. Each renewal pays the collaborator who won that sale, and later engagements don\'t change it. Programs outside any group each pay, so two ungrouped programs that both pay renewals both pay on every renewal.',
      },
      {
        heading: 'When to Use Groups',
        content:
          '**Same collaborator pool:** If programs share collaborators, group them to avoid double payouts.\n\n**Different tiers:** Keep programs separate if they serve different collaborator types (e.g., affiliates vs partners).',
      },
    ],
  },

  'expiration-days': {
    title: 'Engagement Expiration',
    summary:
      'How long an engagement remains valid for attribution. After this many days without a conversion, the engagement expires and won\'t earn credit.',
    learnMoreTopic: 'expiration-days',
  },

  // ============================================
  // Collaborators
  // ============================================
  'referral-code': {
    title: 'Referral Code',
    summary:
      'A unique code that identifies this collaborator in tracking URLs. Customers visit your site using: yoursite.com/?ref=CODE',
    learnMoreTopic: 'referral-code',
  },

  'collaborator-status': {
    title: 'Collaborator Status',
    summary:
      'Active collaborators can earn commissions. Pending collaborators are awaiting approval and are not credited for visits or sales until you activate them. Inactive collaborators cannot earn new commissions but retain their history.',
    learnMoreTopic: 'collaborator-status',
  },

  // ============================================
  // Distributors
  // ============================================

  // Performance Metrics
  'distributor-metrics': {
    title: 'Performance Metrics',
    summary:
      'The measurable actions that collaborators perform to earn credit toward distributions. Select the activities you want to track during each distribution period.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-site-visit': {
    title: 'Site Visited',
    summary:
      'Credits collaborators when a referred visitor lands on your site. Tracks the reach and traffic-driving ability of each collaborator.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-blog-visit': {
    title: 'Blog Post Visited',
    summary:
      'Credits collaborators when visitors view content linked to them. Useful for content creators and influencers.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-product-sold': {
    title: 'Collaborator Product Sold',
    summary:
      'Credits collaborators when a product they own or created is sold. Ideal for course creators, artists, or vendor marketplaces.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-form-submitted': {
    title: 'Form Submitted',
    summary:
      'Credits collaborators when a form submission is attributed to them. Good for lead generation programs.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-coupon-used': {
    title: 'Coupon Code Used',
    summary:
      'Credits collaborators when their unique coupon code is applied at checkout. Direct attribution without tracking links.',
    learnMoreTopic: 'distributor-detail',
  },

  // Distribution Schedule
  'distributor-schedule': {
    title: 'Distribution Schedule',
    summary:
      'When the distributor triggers and creates payment obligations. Performance is tracked between distributions, then rewards are calculated and metrics reset.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-schedule-frequency': {
    title: 'Distribution Frequency',
    summary:
      'How often distributions occur. Weekly for fast-paced programs, monthly for standard payouts, yearly for annual bonuses or profit sharing.',
    learnMoreTopic: 'distributor-detail',
  },

  // Distribution Amount
  'distributor-amount': {
    title: 'Distribution Amount',
    summary:
      'The percentage of revenue that gets distributed to collaborators when a distribution triggers. This pool is then divided according to the incentive structure.',
    learnMoreTopic: 'distributor-detail',
  },

  // Commission Calculation
  'distributor-calculation': {
    title: 'Commission Calculation',
    summary:
      'Which parts of transactions are included when calculating the distribution pool. Controls what revenue counts toward the percentage being distributed.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-discounts': {
    title: 'Account for Discounts',
    summary:
      'When enabled, discount amounts are subtracted from the revenue before calculating distributions. Prevents paying commissions on discounted amounts.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-fees': {
    title: 'Account for Fees',
    summary:
      'When enabled, fee amounts are included in the revenue calculation. Include if you want fees to count toward the distribution pool.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-products': {
    title: 'Commission on Products',
    summary:
      'When enabled, product line item amounts are included in the calculation. The primary source of commission-eligible revenue.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-shipping': {
    title: 'Account for Shipping',
    summary:
      'When enabled, shipping costs are included in the revenue calculation. Include if you want shipping revenue to be commissionable.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-taxes': {
    title: 'Account for Taxes',
    summary:
      'When enabled, tax amounts are included in the revenue calculation. Usually disabled since taxes aren\'t actual revenue.',
    learnMoreTopic: 'distributor-detail',
  },

  // Incentive Structure
  'distributor-pool': {
    title: 'Incentive Structure',
    summary:
      'Determines how rewards are divided among collaborators when a distribution triggers. Choose based on whether you want equal rewards, performance-based, or winner-take-all.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-pool-equal': {
    title: 'Shared Engagement Pool',
    summary:
      'Rewards are divided equally among all participating collaborators. Everyone who contributed gets an equal share regardless of performance.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-pool-performance': {
    title: 'Performance Weighted Pool',
    summary:
      'Rewards are distributed proportionally based on each collaborator\'s relative performance during the period. Higher performers earn more.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-pool-top-score': {
    title: 'Top Score Wins',
    summary:
      'The entire reward goes to the collaborator with the highest performance score. A winner-take-all competition model.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-detail': {
    title: 'Understanding Distributors',
    sections: [
      {
        heading: 'What is a Distributor?',
        content:
          'Unlike programs that trigger on individual transactions, distributors track aggregate performance over time and distribute rewards on a schedule. They enable reward structures not possible with transaction-based systems.',
      },
      {
        heading: 'How Distributors Work',
        content:
          'The distribution lifecycle:\n\n1. **Schedule Set:** A future date is scheduled for distribution\n2. **Performance Tracked:** The distributor monitors collaborator metrics\n3. **Distribution Triggers:** When the scheduled time arrives\n4. **Obligations Created:** Rewards are calculated based on the incentive structure\n5. **Metrics Reset:** Performance resets for the next period',
      },
      {
        heading: 'Incentive Structures',
        content:
          '**Shared Engagement Pool:** Rewards divided equally among all participants - good for team-based rewards.\n\n**Performance Weighted Pool:** Rewards based on relative performance - motivates individual excellence while rewarding all contributors.\n\n**Top Score Wins:** Entire reward to highest performer - creates competition, ideal for bonus programs.',
      },
      {
        heading: 'Common Use Cases',
        content:
          '**Profit Share Programs:** Course creators paid based on completion rates or content performance.\n\n**Monthly Bonuses:** Top performers receive bonus payments at the end of each month.\n\n**Sales Contests:** Quarterly competitions where the highest seller wins a prize pool.',
      },
    ],
  },

  // ============================================
  // Engagements
  // ============================================
  'engagement-status': {
    title: 'Engagement Status',
    summary:
      'Active engagements can still result in conversions. Converted engagements have been attributed to a sale. Expired engagements exceeded the expiration window without converting.',
    learnMoreTopic: 'engagement-status',
  },

  // ============================================
  // Conversions
  // ============================================
  'conversion-status': {
    title: 'Conversion Status',
    summary:
      'Pending conversions are awaiting approval. Approved conversions generate obligations. Rejected conversions do not earn commissions (e.g., fraudulent or returned orders).',
    learnMoreTopic: 'conversion-status',
  },

  'conversion-type': {
    title: 'Conversion Type',
    summary:
      'Sale conversions are from purchases. Renewal conversions are from later payments on a subscription, and they pay the collaborator who earned its first sale, even if someone else referred the customer since. Lead conversions are from form submissions or signups.',
    learnMoreTopic: 'conversion-type',
  },

  // ============================================
  // Obligations
  // ============================================
  'obligation-status': {
    title: 'Obligation Status',
    summary:
      'Pending obligations are approved but not yet paid. Paid obligations have been fulfilled. Voided obligations were cancelled (e.g., order refunded after approval).',
    learnMoreTopic: 'obligation-status',
  },

  // ============================================
  // Transactions
  // ============================================
  'transaction-detail-type': {
    title: 'Detail Type',
    summary:
      'Categorizes each line item for commission calculation. Products and subscriptions are typically commissionable; fees, discounts, shipping, and taxes have separate controls.',
    learnMoreTopic: 'transaction-detail-type',
  },

  'transaction-status': {
    title: 'Transaction Status',
    summary:
      'Pending transactions are awaiting fulfillment. Completed transactions have been shipped/delivered. Refunded transactions had payment returned to the customer.',
    learnMoreTopic: 'transaction-status',
  },

  // ============================================
  // Fulfillments
  // ============================================
  'fulfillment-status': {
    title: 'Fulfillment Status',
    summary:
      'Pending fulfillments are scheduled for payment. Paid fulfillments have been sent to the collaborator. Failed fulfillments encountered a payment error.',
    learnMoreTopic: 'fulfillment-status',
  },

  // ============================================
  // Collaborator Dashboard
  // ============================================
  'collab-referral-code': {
    title: 'Your Referral Code',
    summary:
      'Your unique code that identifies you when customers visit through your links. Share URLs like yoursite.com/?ref=YOURCODE to get credit for referrals.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-referral-url': {
    title: 'Referral URLs',
    summary:
      'Links that include your referral code. When customers click these links, any purchases they make can be attributed to you for commissions.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-available-balance': {
    title: 'Payable',
    summary:
      'Rewards that have been approved and not paid yet. This amount is owed to you and goes out with the next payout.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-pending-balance': {
    title: 'Awaiting Approval',
    summary:
      'Rewards from sales that have not been approved yet. They become payable once the sale is approved, and they are dropped if it is rejected.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-this-month': {
    title: 'This Month',
    summary:
      'Payable and paid rewards from sales made during the current calendar month. Rewards still awaiting approval are not included.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-lifetime-earnings': {
    title: 'Lifetime Earnings',
    summary:
      'Everything you have earned since joining: payable plus paid. Rewards still awaiting approval are not included.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings': {
    title: 'Your Earnings',
    summary:
      'Track your commissions and payment history. The Commissions tab shows individual sales, while Payments shows when money was sent to you.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-activity': {
    title: 'Commission Activity',
    summary:
      'Sales attributed to your referrals. Each row shows an order, what the customer paid, and the commission you earned from it.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-activity-status': {
    title: 'Activity Status',
    summary:
      'Pending = being reviewed (usually 30-60 days for refund protection). Approved = confirmed, waiting for next payout. Paid = money sent. Rejected = cancelled (refund, fraud, etc.).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-commission': {
    title: 'Your Commission',
    summary:
      'The amount you earned from this sale, calculated based on your program\'s commission rate (e.g., 10% of order total).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-payments': {
    title: 'Payments',
    summary:
      'Your payout history showing when money was actually sent to you. Each payment bundles multiple approved commissions together.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-rewards': {
    title: 'Rewards',
    summary:
      'Commissions earned from successful referrals and conversions. Each reward represents money owed to you for driving a sale or conversion.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-reward-status': {
    title: 'Reward Status',
    summary:
      'Pending rewards are being reviewed. Approved rewards are confirmed and awaiting payout. Paid rewards have been sent to you. Rejected rewards were cancelled (e.g., due to refund).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-engagements': {
    title: 'Engagements',
    summary:
      'Records of customer interactions attributed to you - like link clicks, coupon uses, or content views. Engagements connect you to potential sales.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-engagement-type': {
    title: 'Engagement Type',
    summary:
      'How the customer interacted with your referral. Common types include site visits (from referral links), coupon codes used, and content visits.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-coupons': {
    title: 'Coupon Codes',
    summary:
      'Discount codes assigned to you. When customers use your coupon at checkout, the sale is attributed to you even without a referral link.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-metrics': {
    title: 'Performance Metrics',
    summary:
      'Your activity scores used for bonus distributions and rankings. Metrics track actions like site visits driven, coupons used, and content engagement.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-metrics-score': {
    title: 'Performance Score',
    summary:
      'A numeric score based on your tracked activities during the distribution period. Higher scores can mean larger shares of bonus pools or winning competitions.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-metrics-rank': {
    title: 'Your Standing',
    summary:
      'Your percentile ranking compared to other partners. "Top 15%" means you\'re outperforming 85% of active collaborators during this period.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-distribution': {
    title: 'Distributions',
    summary:
      'Scheduled bonus payouts based on your performance metrics. Unlike per-sale commissions, distributions reward your overall activity over a period (weekly, monthly, etc.).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-profile': {
    title: 'Your Profile',
    summary:
      'Your account information including name, email, and referral code. Keep your profile updated to ensure you receive communications and payouts.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-dashboard-detail': {
    title: 'Understanding Your Dashboard',
    sections: [
      {
        heading: 'How Earnings Work',
        content:
          'When customers make purchases through your referral links or coupon codes, you earn commissions. These start as **Awaiting approval**, become **Payable** once the sale is approved, and are **Paid** when you receive the money.',
      },
      {
        heading: 'Referral Links & Coupons',
        content:
          'You have two main ways to drive attributed sales:\n\n**Referral Links:** URLs containing your unique code (e.g., site.com/?ref=YOURCODE). When customers click and purchase, you get credit.\n\n**Coupon Codes:** Discount codes assigned to you. Customers using your coupon are attributed to you regardless of how they found the site.',
      },
      {
        heading: 'Balance Types',
        content:
          '**Awaiting approval:** Rewards from sales that have not been approved yet.\n\n**Payable:** Rewards that are approved and not paid yet.\n\n**Paid:** Rewards that have been paid to you.\n\n**Lifetime Earnings:** Payable plus paid.',
      },
      {
        heading: 'Performance Distributions',
        content:
          'Some programs offer bonus payouts based on your performance metrics - like total traffic driven or coupons used. These are separate from per-sale commissions and reward your overall activity during a period.',
      },
      {
        heading: 'Tips for Success',
        content:
          '- Share your referral links on social media, blogs, and with your audience\n- Use coupon codes for offline or verbal referrals\n- Check your engagements to see what\'s working\n- Monitor your pending balance to track upcoming payouts',
      },
    ],
  },

  // ============================================
  // Performance Screen
  // ============================================
  'collab-performance': {
    title: 'Your Performance',
    summary:
      'Track your activity and see how you\'re performing. This includes site visits you\'ve driven, coupons used, content views, and more.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-standing': {
    title: 'Your Standing',
    summary:
      'How you compare to other active partners. This shows your percentile ranking - "Top 10%" means you\'re performing better than 90% of partners.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-activity': {
    title: 'Recent Activity',
    summary:
      'Individual engagement events attributed to you. Use this to see detailed records of site visits, coupon uses, and other tracked actions.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-type': {
    title: 'Activity Type',
    summary:
      'The type of engagement that occurred. Site visits come from referral links, coupon uses from discount codes, and so on.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-converted': {
    title: 'Converted',
    summary:
      'Whether this engagement resulted in a sale. "Yes" means the visitor made a purchase and you earned a commission.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  // ============================================
  // Earnings Screen
  // ============================================
  'collab-earnings-confirmed': {
    title: 'Payable',
    summary:
      'Commissions that have been approved and not paid yet. They go out with the next payout.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-estimated': {
    title: 'Estimated Bonus',
    summary:
      'Performance bonus based on your current standing. This is an estimate that can change - if others outperform you before the payout date, the amount may decrease.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-pending': {
    title: 'Awaiting Approval',
    summary:
      'Commissions from sales that have not been approved yet. They become payable once the sale is approved.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-commissions': {
    title: 'Commissions',
    summary:
      'Earnings from individual sales attributed to you. Each commission is tied to a specific order and calculated based on your program\'s rate.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-commission-amount': {
    title: 'Your Commission',
    summary:
      'The amount you earned from this sale. Calculated as a percentage of the order total (e.g., 10% of $100 = $10) or a fixed amount per sale.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-status': {
    title: 'Commission Status',
    summary:
      'Awaiting approval = the sale has not been approved yet. Payable = approved, not paid yet. Paid = paid to you. Rejected = cancelled due to refund, fraud, or other issue.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-payments': {
    title: 'Payment History',
    summary:
      'Records of money sent to you. Each payment bundles multiple approved commissions and bonuses into a single payout.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  // ============================================
  // Collaborator Groups
  // ============================================
  'what-is-collaborator-group': {
    title: 'What is a Collaborator Group?',
    summary:
      'A named set of collaborators you can manage together. Add or remove members at any time.',
  },

  'collaborator-group-name': {
    title: 'Group Name',
    summary:
      'A short, recognizable label for the group. Shown wherever the group is referenced.',
  },

  'collaborator-group-description': {
    title: 'Description',
    summary:
      'Optional context about who this group represents. Useful for region, cohort, role, or campaign labels.',
  },

  'collaborator-group-structure': {
    title: 'Group Structure',
    summary:
      'How members relate to each other inside the group. Flat treats every member equally with no relationships between them.',
  },

  'collaborator-group-members': {
    title: 'Members',
    summary:
      'The collaborators that belong to this group. Changes are tracked in the activity feed.',
  },
}

/**
 * Get tooltip content for a topic.
 * Returns undefined if the topic only has drawer content.
 */
export function getTooltipContent(topic: HelpTopic): HelpTooltipContent | undefined {
  const content = helpContent[topic]
  if (!content || isDrawerContent(content)) {
    return undefined
  }
  return content
}

/**
 * Get drawer content for a topic.
 * Returns undefined if the topic only has tooltip content.
 */
export function getDrawerContent(topic: HelpTopic): HelpDrawerContent | undefined {
  const content = helpContent[topic]
  if (!content || !isDrawerContent(content)) {
    return undefined
  }
  return content
}
