<style>
    .org-chart { --org-line: rgb(209 213 219); }
    .dark .org-chart { --org-line: rgb(255 255 255 / 0.15); }

    .org-tree, .org-tree ul { list-style: none; margin: 0; padding: 0; display: flex; justify-content: center; }
    .org-tree ul { position: relative; padding-top: 28px; align-items: flex-start; }
    .org-tree li { position: relative; display: flex; flex-direction: column; align-items: center; padding: 28px 10px 0; }
    .org-tree > li { padding-top: 0; }

    /* Horizontal bar + drop to each child */
    .org-tree ul > li::before,
    .org-tree ul > li::after { content: ''; position: absolute; top: 0; width: 50%; height: 28px; border-top: 2px solid var(--org-line); }
    .org-tree ul > li::before { right: 50%; }
    .org-tree ul > li::after { left: 50%; border-left: 2px solid var(--org-line); }
    .org-tree ul > li:first-child::before,
    .org-tree ul > li:last-child::after { border-top: 0; }
    /* The last child is drawn by its curved ::before, set 2px over so it meets the line in from the parent */
    .org-tree ul > li:last-child:not(:only-child)::after { border-left: 0; }
    .org-tree ul > li:last-child::before { right: calc(50% - 2px); width: calc(50% + 2px); border-right: 2px solid var(--org-line); border-top-right-radius: 10px; }
    .org-tree ul > li:first-child::after { border-top-left-radius: 10px; }
    .org-tree ul > li:only-child::before { display: none; }
    .org-tree ul > li:only-child::after { border-top: 0; border-radius: 0; }

    /* Line down from a parent to its children's bar */
    .org-tree ul::before { content: ''; position: absolute; top: 0; left: 50%; height: 28px; border-left: 2px solid var(--org-line); }

    /* Departments hang from their ministry in a vertical stack */
    .org-stack { position: relative; margin-left: 18px; padding-left: 18px; border-left: 2px solid var(--org-line); }
    .org-stack > .org-dept { position: relative; }
    .org-stack > .org-dept::before { content: ''; position: absolute; left: -18px; top: 50%; width: 16px; border-top: 2px solid var(--org-line); }
    .org-stack > :last-child::after { content: ''; position: absolute; left: -20px; top: calc(50% + 1px); bottom: -2px; border-left: 4px solid rgb(249 250 251); }
    .dark .org-stack > :last-child::after { border-left-color: rgb(3 7 18); }

    .org-match { outline: 3px solid rgb(250 204 21); outline-offset: 3px; }
    .org-drop { outline: 2px dashed var(--color-primary-500, #3b82f6); outline-offset: 6px; border-radius: 1rem; }
</style>
